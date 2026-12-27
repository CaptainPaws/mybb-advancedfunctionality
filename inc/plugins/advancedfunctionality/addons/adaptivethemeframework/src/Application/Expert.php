<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Build\ArtifactVerifier;
use ATF\Infrastructure\Storage;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

require_once __DIR__.'/StudioText.php';

final class Expert
{
    public static function cssInput(object $request): array
    {
        require_once dirname(__DIR__).'/Expert/CssModules.php';
        $ids = $request->get_input('cssId', \MyBB::INPUT_ARRAY);
        $sources = $request->get_input('cssSource', \MyBB::INPUT_ARRAY);
        if (count($ids) > \ATF\Expert\CssModules::MAX_MODULES || array_keys($ids) !== array_keys($sources)) {
            throw new \DomainException('atf.css_limit');
        }
        $modules = [];
        foreach ($ids as $key=>$id) {
            $source = $sources[$key];
            if (!is_string($id) || !is_string($source)) throw new \DomainException('atf.css_module');
            if ($id === '' && trim($source) === '') continue;
            $modules[] = (object)['id'=>$id,'source'=>$source];
        }
        return $modules;
    }

    private static function code(string $language): string
    {
        global $lang;
        $url = af_asset_build_url('/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/vendor/codemirror/studio-codemirror.js');
        $locale = explode('/', (string)($lang->language ?? ''), 2)[0];
        return ' data-atf-expert-editor="'.$language.'" data-atf-editor-url="'.UI::e($url).'" data-atf-editor-lang="'.UI::e($locale).'"
            data-atf-syntax="'.StudioText::label('expert_syntax').'" data-atf-editor-unavailable="'.StudioText::label('expert_editor_unavailable').'"';
    }

    private static function scripts(array $modules, string $form, string $hidden): void
    {
        require_once dirname(__DIR__).'/Expert/ScriptModules.php';
        require_once dirname(__DIR__).'/Runtime/Safety.php';
        $t = [StudioText::class, 'label'];
        echo '<details open><summary>'.$t('expert_scripts').'</summary><p>'.$t('script_editor_help').'</p>';
        if (\ATF\Runtime\Safety::mode() !== 'normal') echo '<p>'.$t('expert_scripts_safe').'</p>';
        try {
            $storage = Storage::configured();
            $sources = array_map(static fn($module): string => \ATF\Expert\ScriptModules::source($storage,$module),$modules);
        } catch (\Throwable $error) {
            echo '<p role="status">'.$t('expert_scripts_storage').'</p></details>';
            return;
        }
        echo $form.' data-atf-script-editor>'.$hidden.'<fieldset><legend>'.$t('expert_scripts').'</legend>';
        for ($index = 0; $index < \ATF\Expert\ScriptModules::MAX_MODULES; $index++) {
            $module = $modules[$index] ?? null;
            $summary = !empty($module->title) ? UI::e($module->title) : $t('expert_module').' '.($index+1);
            echo '<details'.($module || $index === 0 ? ' open' : '').'><summary>'.$summary.'</summary>
                <label>'.$t('script_title').' <input name="scriptTitle[]" maxlength="96" value="'.UI::e($module->title ?? '').'"></label>
                <label>'.$t('expert_module_id').' <input name="scriptId[]" value="'.UI::e($module->id ?? '').'"
                    maxlength="32" pattern="[a-z][a-z0-9-]{0,31}"></label>
                <textarea name="scriptSource[]" maxlength="'.\ATF\Expert\ScriptModules::MAX_SOURCE.'" rows="7"
                    aria-label="'.$t('expert_scripts').'" spellcheck="false"'.self::code('javascript').'>'
                    .UI::e($sources[$index] ?? '').'</textarea><button type="button" data-atf-format>'.$t('expert_format').'</button>';
            echo '<label>'.$t('script_page').' <select name="scriptPage[]">';
            foreach (\ATF\Expert\ScriptModules::PAGES as $page) {
                echo '<option'.(($module->page ?? 'all') === $page ? ' selected' : '').' value="'.$page.'">'.$t('script_page_'.$page).'</option>';
            }
            echo '</select></label><label>'.$t('script_purpose').' <input name="scriptPurpose[]" maxlength="191" value="'
                .UI::e($module->purpose ?? '').'"></label><label>'.$t('script_load_file')
                .' <input type="file" accept=".js,text/javascript" data-atf-script-file="'.$t('script_file_error').'"></label>';
            if ($module) echo '<p>SHA-256 <code>'.UI::e($module->digest).'</code></p>';
            echo '</details>';
        }
        echo '<button name="studio_action" value="families.javascript">'.$t('expert_save_draft').'</button></fieldset></form></details>';
    }

    public static function renderTrusted(string $form, string $hidden, ?array $view, bool $editable): void
    {
        if (!StudioV1::granted('javascript')) return;
        require_once __DIR__.'/ScriptTrust.php';
        $t = [StudioText::class, 'label'];
        $status = ScriptTrust::previewStatus();
        echo '<p role="status">'.($status['available'] ? $t('expert_preview_isolated') : $t('expert_scripts_disabled')).'</p>';
        if (!$status['available']) {
            echo '<details><summary>'.$t('expert_trust').'</summary><p>'.UI::e(ScriptTrust::PREVIEW_BLOCKED).'</p></details>';
        }
        if (!$editable || !$view) {
            echo '<p>'.$t('expert_readonly').'</p>';
        } elseif (!StudioV1::allowed('javascript')) {
            echo '<p>'.$t('expert_block_scripts').'</p>';
        } else {
            self::scripts($view['config']->extensions->javascript,$form,$hidden);
            echo '<details><summary>'.$t('script_api').'</summary><p>'.$t('script_api_help').'</p>'
                .'<pre>ATFVisual.effect("atf.index.forum-card", "fade", "load", 600);'."\n"
                .'ATFVisual.effect("atf.index.forum-card", "glow", "hover", 450);'."\n"
                .'ATFVisual.effect("atf.studio.card", "rise", "load", 800);'."\n"
                .'ATFVisual.log("Ready");</pre></details>';
            if (!$status['available'] || !StudioV1::allowed('preview')) return;
            require_once __DIR__.'/ForumPreview.php';
            echo $form.' data-atf-script-preview>'.$hidden.'<div class="af-acp-actions"><label>'.$t('script_scenario').' <select name="scenario">';
            foreach (array_merge(['component'],ForumPreview::scenarios()) as $scenario) {
                if ($scenario !== 'component' && !ForumPreview::active($scenario)) continue;
                $label = $scenario === 'component' ? 'forum_preview_playground' : 'forum_preview_'.str_replace('-','_',$scenario);
                echo '<option value="'.$scenario.'">'.$t($label).'</option>';
            }
            echo '</select></label><label>'.$t('script_width').' <select name="width">';
            foreach ([320,390,834,1440] as $width) echo '<option value="'.$width.'">'.$width.' px</option>';
            echo '</select></label><button name="studio_action" value="script.preview">'.$t('script_run').'</button>'
                .'<button name="scriptDemo" value="1">'.$t('script_demo').'</button>'
                .'<button type="button" data-atf-script-stop>'.$t('script_stop').'</button></div>'
                .'<output role="status" data-atf-script-error="'.$t('script_error').'" data-atf-script-ready="'.$t('script_ready').'"'
                .' data-atf-script-starting="'.$t('script_starting').'"></output>'
                .'<ul data-atf-script-status></ul><div class="atf-preview-viewport" data-atf-script-viewport></div></form>';
        }
    }

    public static function render(object $db, array $row, string $form, string $hidden, ?array $view, bool $editable): void
    {
        $t = [StudioText::class, 'label'];
        if (!StudioV1::enabled('expert_mode_enabled')) return;
        $resolved = $view['resolved'] ?? null;
        if (!$editable) {
            echo '<p role="status">'.$t('expert_readonly').'</p>';
        } else {
            $blocked = [];
            if (!StudioV1::canEditSchema() || !$view) $blocked[] = $t('expert_block_schema');
            if (!StudioV1::allowed('css') || !StudioV1::allowed('edit') || !$view) $blocked[] = $t('expert_block_css');
            if (!StudioV1::allowed('templates') || !StudioV1::allowed('edit')) $blocked[] = $t('expert_block_templates');
            if (!StudioV1::allowed('templates') || !StudioV1::allowed('assets')
                || !StudioV1::mediaEnabled()) $blocked[] = $t('expert_block_media');
            if ($blocked) {
                echo '<details open><summary>'.$t('expert_blocked').'</summary><ul><li>'
                    .implode('</li><li>', $blocked).'</li></ul></details>';
            }
        }
        if ($editable && StudioV1::canEditSchema() && $view) {
            require_once dirname(__DIR__).'/Build/Compiler.php';
            $canonical = \ATF\Build\Compiler::canonicalJson($view['config']);
            $readable = json_encode(json_decode($canonical,false,64,JSON_THROW_ON_ERROR),
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,64);
            echo '<details><summary>'.$t('expert_schema').'</summary>'.$form.' data-atf-schema-editor>'.$hidden
                .'<p>'.$t('expert_schema_scope').'</p><textarea name="familyConfig" required maxlength="524288" rows="18"
                aria-label="'.$t('expert_schema').'" spellcheck="false"'.self::code('json').'>'.UI::e($readable).'</textarea>
                <button type="button" data-atf-format>'.$t('expert_format').'</button>
                <button type="button" data-atf-definition>'.$t('expert_definition').'</button>'
                .(StudioV1::allowed('preview') ? '<button type="button" data-atf-visual-preview>'.$t('expert_check').'</button>' : '')
                .'<button name="studio_action" value="families.schema">'.$t('expert_save_draft').'</button></form></details>';
        }
        if ($editable && StudioV1::allowed('css') && $view) {
            require_once dirname(__DIR__).'/Expert/CssModules.php';
            echo $form.' data-atf-css-editor id="atf-expert-css-modules" tabindex="-1">'.$hidden
                .'<fieldset><legend>'.$t('expert_css_modules').'</legend><p>'.$t('expert_css_scope').'</p>';
            $modules = $view['config']->extensions->css;
            for ($index = 0; $index < \ATF\Expert\CssModules::MAX_MODULES; $index++) {
                $module = $modules[$index] ?? null;
                echo '<details'.($module || $index === 0 ? ' open' : '').'><summary>'.$t('expert_module').' '.($index+1).'</summary>
                    <label>'.$t('expert_module_id').' <input name="cssId[]" value="'.UI::e($module->id ?? '').'"
                        maxlength="32" pattern="[a-z][a-z0-9-]{0,31}"></label>
                    <textarea name="cssSource[]" maxlength="'.\ATF\Expert\CssModules::MAX_SOURCE.'" rows="16"
                        aria-label="'.$t('expert_css_modules').'" spellcheck="false"'.self::code('css').'>'
                        .UI::e($module->source ?? '').'</textarea><button type="button" data-atf-format>'.$t('expert_format').'</button></details>';
            }
            echo (StudioV1::allowed('preview') ? '<button type="button" data-atf-visual-preview>'.$t('expert_check').'</button>' : '')
                .'<button name="studio_action" value="families.css">'.$t('expert_save_draft').'</button></fieldset></form>';
        }
        if (StudioV1::allowed('templates') && StudioV1::allowed('assets')
            && StudioV1::mediaEnabled()) {
            echo $form.' enctype="multipart/form-data">'.$hidden.'<fieldset><legend>'.$t('expert_quarantine').'</legend>
                <input type="file" name="media" required accept="image/svg+xml">
                <button name="studio_action" value="media.submit">'.$t('expert_inspect').'</button></fieldset></form>';
        }
        if (StudioV1::allowed('templates') && StudioV1::allowed('assets')
            && StudioV1::mediaEnabled()) {
            global $mybb;
            $mediaId = $mybb->get_input('editSvg', \MyBB::INPUT_INT);
            $source = '';
            if ($mediaId > 0 && $db->table_exists('af_atf_media')) {
                $actor = (int)$mybb->user['uid'];
                try {
                    $query = $db->write_query('SELECT original_hash FROM '.TABLE_PREFIX."af_atf_media
                        WHERE id={$mediaId} AND actor={$actor} AND mime='image/svg+xml'", true);
                    $record = $query ? $db->fetch_array($query) : null;
                    if (!$record) throw new \DomainException('atf.svg_source');
                    require_once dirname(__DIR__).'/Infrastructure/Storage.php';
                    $source = Storage::configured()->readPrivate($record['original_hash'], 524288);
                } catch (\Throwable $error) {
                    echo '<p role="alert">'.$t('expert_svg_unavailable').'</p>';
                }
            }
            echo $form.'>'.$hidden.'<fieldset><legend>'.$t('expert_source').'</legend>
                <textarea name="svgSource" aria-label="'.$t('expert_code').'" required maxlength="524288" rows="10" cols="75" spellcheck="false"'.self::code('xml').'>'.UI::e($source).'</textarea>
                <button type="button" data-atf-format>'.$t('expert_format').'</button>
                <button name="studio_action" value="media.source">'.$t('expert_submit').'</button></fieldset></form>';
        }
        if ($editable && StudioV1::allowed('templates') && $view) {
            require_once __DIR__.'/ComponentEditor.php';
            foreach (\ATF\Components\VisualContract::catalog() as $id=>$entry) {
                $contract = $entry['contract'];
                if (!$entry['active'] || !$entry['responseModes'] || $contract['criticality'] !== 'presentation'
                    || $contract['type'] === 'primitive') continue;
                $slots = $resolved->templates->$id->slots ?? array_keys($contract['slots']);
                if ($id === 'atf.studio.card' && count($slots) === 3 && !in_array('actions', $slots, true)) {
                    $slots[] = 'actions';
                }
                echo '<details><summary>'.$t('expert_template').' · '.UI::e(ComponentEditor::name($id,$contract)).'</summary>'
                    .$form.' data-atf-template-editor>'.$hidden.'<input type="hidden" name="component" value="'.UI::e($id).'">'
                    .(StudioV1::allowed('preview') && $entry['preview']
                        ? '<p><a data-atf-open-component href="#atf-component-'.UI::e($id).'">'.$t('expert_component_style').'</a></p>' : '')
                    .'<fieldset><legend>'.$t('expert_slots').'</legend>';
                foreach ($slots as $position=>$slot) {
                    $protected = !empty($contract['slots'][$slot]['protected']);
                    echo '<label>'.($position+1).' <select name="slotOrder[]">';
                    foreach ($contract['slots'] as $key=>$spec) {
                        if (($protected || !empty($spec['protected'])) && $key !== $slot) continue;
                        echo '<option value="'.UI::e($key).'"'.($slot === $key ? ' selected' : '').'>'.UI::e($key)
                            .(!empty($spec['protected']) ? ' · '.$t('expert_protected') : '').'</option>';
                    }
                    echo '</select></label>';
                }
                echo '</fieldset>';
                if ($contract['version'] === \ATF\Components\VisualContract::VERSION) {
                    $decoration = $resolved->templates->$id->decoration ?? null;
                    echo '<fieldset><legend>'.$t('expert_decor').'</legend><p>'.$t('expert_decor_hint').'</p>
                        <textarea name="decoration" maxlength="8192" rows="8" cols="75" spellcheck="false"
                            aria-label="'.$t('expert_decor').'"'.self::code('json').'>'.UI::e($decoration !== null
                                ? (json_encode($decoration, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '') : '').'</textarea></fieldset>';
                }
                echo (StudioV1::allowed('preview') && $entry['preview']
                    ? '<button type="button" data-atf-visual-preview>'.$t('expert_check').'</button>' : '')
                    .'<button name="studio_action" value="families.template">'.$t('expert_save').'</button></form></details>';
            }
        }
        if (!StudioV1::allowed('css') || !$db->table_exists('af_atf_build_artifacts')) return;
        $p = TABLE_PREFIX;
        $query = $db->write_query("SELECT a.*,o.kind FROM {$p}af_atf_build_artifacts a
            JOIN {$p}af_atf_operations o ON o.id=a.operation_id AND o.state='done' AND o.kind IN ('compile_snapshot','compile_preview')
            JOIN {$p}af_atf_family_revisions r ON r.id=a.snapshot_id
            WHERE r.family_id=".(int)$row['family_id']." AND r.state='snapshot' ORDER BY a.operation_id DESC LIMIT 1", true);
        if (!$query || !($record = $db->fetch_array($query))) return;
        require_once dirname(__DIR__).'/Build/ArtifactVerifier.php';
        try {
            $verified = (new ArtifactVerifier(Storage::configured()))->verify($record);
        } catch (\Throwable $error) {
            $id = bin2hex(random_bytes(12));
            error_log('[ATF] '.$id.' expert_artifact '.$error::class);
            echo '<p role="alert">'.$t('build_integrity').' '.$id.'</p>';
            return;
        }
        echo '<details><summary>CSS · '.UI::e($verified['hash']).'</summary>
            <textarea readonly rows="16" cols="90" aria-label="'.$t('expert_css').'"'.self::code('css').'>'.UI::e($verified['css']).'</textarea></details>';
    }
}
