<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_Adaptivethemeframework as Admin;
use AF_Admin_UI as UI;
use ATF\Tokens\Resolver;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

final class FamilyCatalog
{
    public static function rows(object $db, ?int $snapshot = null): ?array
    {
        $prefix = TABLE_PREFIX.'af_atf_';
        $details = $snapshot === null ? ",
            JSON_UNQUOTE(JSON_EXTRACT(r.config_json, '$.compatibility.description')) AS description,
            JSON_EXTRACT(r.config_json, '$.tokens.semantic') AS semantic_tokens,
            JSON_EXTRACT(r.config_json, '$.tokens.family') AS family_tokens" : '';
        $filter = $snapshot === null ? '' : ' AND r.id='.$snapshot;
        $result = $db->write_query("SELECT r.id,r.family_id,r.revision_no,r.edit_version,r.state,f.slug,f.name,f.origin,f.status AS family_status,f.active_revision_id{$details}
            FROM {$prefix}family_revisions r JOIN {$prefix}families f ON f.id=r.family_id
            WHERE r.state IN ('draft','snapshot','active','historical'){$filter}
            ORDER BY f.name,(r.state='draft') DESC,(r.id=f.active_revision_id) DESC,r.revision_no DESC", true);
        if (!$result) return null;
        $rows = [];
        while ($row = $db->fetch_array($result)) $rows[(int)$row['id']] = $row;
        return $rows;
    }

    private static function label(string $key): string
    {
        return UI::e(self::raw($key));
    }

    public static function render(object $db, object $request, bool $schemaReady): void
    {
        global $lang;
        $rows = $schemaReady ? self::rows($db) : null;
        $groups = [];
        foreach ($rows ?? [] as $row) $groups[$row['slug']][] = $row;
        $registry = af_atf_visual_family_registry();
        if (isset($registry['astral'])) $registry['astral']['label'] = $lang->atf_studio_catalog_astral_title;
        $order = array_flip(['gothic','grimdark','fantasy','cyberpunk','astral','minimal']);
        $registry = array_replace(array_intersect_key($order, $registry), $registry);
        $previewable = af_atf_previewable_visual_families() + af_atf_ready_visual_families();
        $canPreviewLegacy = StudioV1::allowed('preview') && af_atf_can_preview_families();
        $canCreate = $rows !== null && StudioV1::allowed('create');
        $canEdit = StudioV1::allowed('edit');
        $copy = max(0, $request->get_input('copy', \MyBB::INPUT_INT));
        $mode = $request->get_input('create');
        $legacy = $request->get_input('copyFamily');
        $legacyPreview = $request->get_input('atf_preview_family');
        if ($copy || $legacy !== '') $mode = 'copy';
        echo '<section class="atf-studio-landing"><h2>'.self::label('families').'</h2>';
        if ($rows === null) {
            echo '<p role="status">'.($schemaReady ? self::label('query_unavailable') : UI::e($lang->atf_studio_schema_blocked)).'</p>';
        }
        if ($canCreate && in_array($mode, ['base','copy'], true)) {
            self::creation($rows, $registry, $mode, $copy, $canPreviewLegacy ? $legacy : '', $request);
            echo '</section>';
            return;
        }
        if ($canPreviewLegacy && isset($previewable[$legacyPreview])) {
            Admin::previewAssets();
            require_once dirname(__DIR__,2).'/admin-visual-families.php';
            echo '<div class="af-acp-actions">'.UI::link(Admin::url('studio'), $lang->atf_studio_catalog_families);
            if ($canCreate && isset(af_atf_previewable_visual_families()[$legacyPreview])) {
                echo UI::link(Admin::url('studio', ['copyFamily'=>$legacyPreview]), $lang->atf_studio_catalog_copy, true);
            }
            echo '</div>';
            af_atf_admin_visual_family_preview($legacyPreview);
            echo '</section>';
            return;
        }
        if ($canCreate) {
            echo '<div class="af-acp-panel atf-studio-create-bar">'
                .UI::link(Admin::url('studio', ['create'=>'base']), $lang->atf_studio_catalog_create, true).'</div>';
        }
        echo '<div class="af-atf-family-grid">';
        foreach ($registry as $slug=>$profile) {
            $revisions = $groups[$slug] ?? [];
            self::card($profile['label'], $revisions, $slug, $canCreate, $canEdit,
                $canPreviewLegacy && isset($previewable[$slug]), $rows !== null);
            unset($groups[$slug]);
        }
        foreach ($groups as $revisions) {
            self::card($revisions[0]['name'], $revisions, '', $canCreate, $canEdit, false, true);
        }
        echo '</div>';
        if (!$canCreate && $rows !== null) {
            echo '<p role="note">'.UI::e(StudioV1::granted('create') ? $lang->atf_studio_workspace_mode_families
                : $lang->atf_studio_workspace_mode_permission).'</p>';
        }
        echo '</section>';
    }

    private static function card(string $name, array $revisions, string $system, bool $canCreate, bool $canEdit,
        bool $legacyPreview, bool $readable): void
    {
        global $lang;
        $first = $revisions[0] ?? null;
        echo '<article class="af-acp-panel af-atf-family-card atf-studio-family-card">';
        if ($system !== '') {
            echo af_atf_family_thumbnail($system);
        } else {
            self::palette($first);
        }
        $description = $first['description'] ?? '';
        echo '<h3>'.UI::e($name).'</h3>';
        if ($description === '' && $system !== '') $description = af_atf_header_lang('vf_description_'.$system);
        echo '<p>'.($description !== '' ? UI::e($description) : self::label('no_description')).'</p>';
        echo '<p class="atf-studio-family-state">'.self::label(($first['origin'] ?? 'system') === 'system' ? 'system' : 'custom')
            .' · '.($first ? self::label($first['state']) : self::label($readable ? 'legacy' : 'studio_unavailable')).'</p>';
        if ($first) {
            self::actions($first, $canCreate, $canEdit);
            if (count($revisions) > 1) {
                echo '<details><summary>'.self::label('revisions').'</summary><ul>';
                foreach ($revisions as $revision) {
                    echo '<li><span>#'.(int)$revision['revision_no'].' · '.self::label($revision['state']).'</span>';
                    self::actions($revision, $canCreate, $canEdit);
                    echo '</li>';
                }
                echo '</ul></details>';
            }
        } else {
            if (!$legacyPreview) echo '<p>'.self::label('legacy_preview_blocked').'</p>';
        }
        if ($legacyPreview) {
            echo '<div class="af-acp-actions">'.UI::link(Admin::url('studio', ['atf_preview_family'=>$system]),
                $lang->atf_studio_catalog_legacy_preview);
            if ($canCreate && !$first && isset(af_atf_previewable_visual_families()[$system])) {
                echo UI::link(Admin::url('studio', ['copyFamily'=>$system]), $lang->atf_studio_catalog_copy);
            }
            echo '</div>';
        }
        echo '</article>';
    }

    private static function palette(array $row): void
    {
        require_once dirname(__DIR__).'/Tokens/Resolver.php';
        $schema = Resolver::core();
        $semantic = json_decode($row['semantic_tokens'] ?? '', true);
        $family = json_decode($row['family_tokens'] ?? '', true);
        echo '<div class="atf-studio-family-palette" role="img" aria-label="'.self::label('palette_preview').'" title="'
            .self::label('palette_preview').'">';
        foreach (['color.surface', 'color.surface-raised', 'color.accent'] as $id) {
            $value = $family[$id] ?? $semantic[$id] ?? null;
            $color = is_string($value) && preg_match('/^#[a-f0-9]{6}$/iD', $value)
                ? $value : $schema[$id]['default'];
            echo '<span style="background-color:'.$color.'"></span>';
        }
        echo '</div>';
    }

    private static function actions(array $row, bool $canCreate, bool $canEdit): void
    {
        global $lang;
        $id = (int)$row['id'];
        $edit = $row['state'] === 'draft' && $canEdit;
        echo '<div class="af-acp-actions">'.UI::link(Admin::url('studio', ['snapshot'=>$id]),
            $edit ? $lang->atf_studio_catalog_edit : $lang->atf_studio_catalog_open, true);
        if ($canCreate) {
            echo UI::link(Admin::url('studio', ['copy'=>$id]), $lang->atf_studio_catalog_copy);
        }
        echo '</div>';
    }

    private static function creation(array $rows, array $registry, string $mode, int $copy, string $legacy, object $request): void
    {
        global $lang;
        $cloning = $mode === 'copy';
        $options = [];
        if (StudioV1::allowed('preview') && af_atf_can_preview_families()) {
            foreach (array_intersect_key($registry, af_atf_previewable_visual_families()) as $slug=>$profile) {
                $options['legacy:'.$slug] = [$profile['label'].' · '.self::raw('legacy'), $slug, null];
            }
        }
        foreach ($rows as $id=>$row) {
            $name = $registry[$row['slug']]['label'] ?? $row['name'];
            $options[$id.':'.(int)$row['edit_version']] = [
                $name.' · #'.(int)$row['revision_no'].' · '.self::raw($row['state']),
                isset($registry[$row['slug']]) ? $row['slug'] : '', $row,
            ];
        }
        $selected = $copy && isset($rows[$copy]) ? $copy.':'.(int)$rows[$copy]['edit_version']
            : ($legacy !== '' ? 'legacy:'.$legacy : '');
        echo '<section class="af-acp-panel atf-studio-creation" id="atf-studio-create"><h3>'.self::label('create').'</h3>'
            .'<div class="af-acp-actions">'.UI::link(Admin::url('studio'), $lang->atf_studio_catalog_families)
            .UI::link(Admin::url('studio', ['create'=>'base']), $lang->atf_studio_catalog_base, !$cloning);
        if ($options) echo UI::link(Admin::url('studio', ['create'=>'copy']), $lang->atf_studio_catalog_copy, $cloning);
        echo '</div>';
        if ($cloning && (!$options || ($selected !== '' && !isset($options[$selected])) || ($copy && $selected === ''))) {
            echo '<p role="status">'.self::label('copy_unavailable').'</p></section>';
            return;
        }
        echo '<form method="post" action="'.UI::e(Admin::url('studio_v1')).'" data-atf-create-family>'
            .'<input type="hidden" name="my_post_key" value="'.UI::e($request->post_code).'">'
            .'<input type="hidden" name="studio_action" value="'.($cloning ? 'families.clone' : 'families.create').'">';
        if ($cloning) {
            echo '<label>'.self::label('source').' <select name="creationSource" required>'
                .'<option value="">'.self::label('choose_revision').'</option>';
            foreach ($options as $value=>[$name]) {
                echo '<option value="'.UI::e($value).'"'.($value === $selected ? ' selected' : '').'>'.UI::e($name).'</option>';
            }
            echo '</select></label><div data-atf-source-preview>';
            foreach ($options as $value=>[$name,$system,$row]) {
                echo '<figure data-atf-source="'.UI::e($value).'"'.($value === $selected ? '' : ' hidden').'>';
                if ($system !== '') echo af_atf_family_thumbnail($system);
                else self::palette($row);
                echo '<figcaption>'.UI::e($name).'</figcaption></figure>';
            }
            echo '</div>';
        }
        echo '<p>'.self::label('required_fields').'</p>'
            .'<label>'.UI::e($lang->atf_studio_workspace_name).' <input name="name" maxlength="191" required></label>'
            .'<label>'.UI::e($lang->atf_studio_workspace_slug)
            .' <input name="slug" maxlength="96" pattern="[a-z][a-z0-9]*(?:\x2d[a-z0-9]+)*" aria-describedby="atf-create-slug" required></label>'
            .'<small id="atf-create-slug">'.self::label('slug_hint').'</small>'
            .'<label>'.UI::e($lang->atf_studio_workspace_workspace_description).' <textarea name="description" maxlength="4096"></textarea></label>'
            .'<p>'.self::label($cloning ? 'copy_defaults' : 'base_defaults').'</p>'
            .'<button type="submit">'.UI::e($lang->atf_studio_workspace_draft_create).'</button> '
            .'<output data-atf-create-status data-error="'.self::label('create_failed').'" data-saving="'
            .UI::e($lang->atf_studio_workspace_saving).'" aria-live="polite"></output>'
            .'</form></section>';
    }

    private static function raw(string $key): string
    {
        global $lang;
        return (string)$lang->{'atf_studio_catalog_'.$key};
    }
}
