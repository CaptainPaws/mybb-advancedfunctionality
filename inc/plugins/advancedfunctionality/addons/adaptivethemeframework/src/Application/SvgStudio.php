<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_Adaptivethemeframework as Admin;
use AF_Admin_UI as UI;
use ATF\Assets\Catalog;
use ATF\Assets\Decoration;
use ATF\Assets\Media;
use ATF\Assets\SvgInspector;
use ATF\Components\VisualContract;
use ATF\Infrastructure\Storage;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Assets/Decoration.php';
require_once dirname(__DIR__).'/Assets/Media.php';
require_once dirname(__DIR__).'/Assets/SvgInspector.php';
require_once dirname(__DIR__).'/Infrastructure/Storage.php';
require_once dirname(__DIR__).'/Components/VisualContract.php';

final class SvgStudio
{
    public static function render(object $db, object $request, array $context): void
    {
        $t = [StudioText::class,'label'];
        $p = TABLE_PREFIX.'af_atf_';
        $snapshot = (int)($context['snapshot'] ?? 0);
        $resource = max(0,$request->get_input('resource',\MyBB::INPUT_INT));
        $media = max(0,$request->get_input('mediaId',\MyBB::INPUT_INT));
        $actor = (int)$request->user['uid'];
        $base = ['studio_area'=>'library','library_view'=>'svg_studio','resource'=>$resource,'snapshot'=>$snapshot];
        $form = '<form method="post" action="'.UI::e(Admin::url('studio_v1',$base)).'"';
        $token = '<input name="my_post_key" type="hidden" value="'.UI::e($request->post_code).'">';
        $catalog = new Catalog($db);
        $row = $resource ? $catalog->resource($resource) : null;
        $passport = json_decode($row['passport_json'] ?? '{}',true,64,JSON_THROW_ON_ERROR);
        if ($resource && (!$row || !in_array($row['type'],['svg','ornament','icon'],true)
            || (!empty($row['revision_id']) && ($passport['media']['mime'] ?? '') !== 'image/svg+xml'))) {
            echo '<p role="alert">'.$t('svg_wrong_resource').'</p>';
            return;
        }
        $settings = Decoration::validate((array)($passport['decoration'] ?? []));
        $back = ['studio_area'=>'library','resource_group'=>'frames','resourceType'=>'svg','snapshot'=>$snapshot];
        echo '<section class="atf-svg-studio" data-atf-svg-studio><h2>'.$t('svg_studio').'</h2>'
            .'<p>'.UI::link(Admin::url('studio',$back),StudioText::raw('library_group_svg')).' ';
        if ($resource) {
            echo UI::link(Admin::url('studio',$back+['resource'=>$resource,'inspectRevision'=>(int)$row['revision_id']]),StudioText::raw('catalog_history')).' '
                .UI::link(Admin::url('studio',$back+['resource'=>$resource,'inspectRevision'=>(int)$row['revision_id'],
                    'library_view'=>'compatibility']),StudioText::raw('choice_families')).' ';
        }
        if ($snapshot) {
            echo UI::link(Admin::url('studio',['studio_area'=>'families','snapshot'=>$snapshot,
                'decorateRevision'=>(int)($row['revision_id'] ?? 0)]).'#atf-studio-recipes',StudioText::raw('svg_use_in_frame'));
        }
        echo '</p>';
        $editable = !$row || ($row['origin'] === 'custom' && $row['state'] === 'draft');
        $queue = StudioV1::mediaEnabled();
        if ($editable && $queue) {
            echo '<div class="atf-svg-import">'.$form.' enctype="multipart/form-data">'.$token
                .'<label>'.$t('svg_file').' <input type="file" name="media" accept=".svg,image/svg+xml" required></label> '
                .'<button name="studio_action" value="media.submit">'.$t('svg_inspect').'</button></form>';
            if (StudioV1::allowed('templates')) {
                echo '<details><summary>'.$t('svg_paste').'</summary>'.$form.'>'.$token
                    .'<label>'.$t('svg_source').' <textarea name="svgSource" rows="9" maxlength="524288" required></textarea></label> '
                    .'<button name="studio_action" value="media.source">'.$t('svg_inspect').'</button></form></details>';
            }
            echo '</div>';
        } elseif ($editable) {
            echo '<p role="status">'.$t('asset_upload_blocked').'</p>';
        }

        $ready = false;
        $facts = $bytes = null;
        if ($media) {
            $result = $db->write_query("SELECT m.*,o.state AS job_state FROM {$p}media m
                LEFT JOIN {$p}operations o ON o.id=(SELECT MAX(j.id) FROM {$p}operations j
                    WHERE j.actor=m.actor AND j.target=m.id AND j.kind='svg_inspect')
                WHERE m.id={$media} AND m.actor={$actor} AND m.mime='image/svg+xml'",true);
            $record = $result ? $db->fetch_array($result) : null;
            if (!$record) {
                echo '<p role="alert">'.$t('svg_wrong_resource').'</p>';
            } else {
                $report = json_decode($record['derivative'] ?? '{}',true,32,JSON_THROW_ON_ERROR);
                if ($record['state'] === 'review') {
                    [$facts,$bytes] = Media::configured($db)->inspect($media,$actor);
                    $ready = true;
                    echo '<p role="status">'.$t('svg_verified').'</p>';
                } elseif ($record['state'] === 'accepted') {
                    AssetManager::acceptedMedia($record['derivative'],$snapshot);
                } elseif ($record['state'] === 'rejected') {
                    echo '<p role="status">'.$t('media_review_rejected').'</p>';
                } elseif (($record['job_state'] ?? '') === 'failed' || isset($report['error'])) {
                    $key = 'svg_error_'.str_replace('atf.svg_','',$report['error'] ?? '');
                    if (!isset($GLOBALS['lang']->{'atf_studio_panel_'.$key})) $key = 'svg_error_rejected';
                    echo '<p role="alert">'.$t($key).'</p>';
                    if (!empty($report['detail'])) {
                        echo '<details><summary>'.$t('catalog_technical').'</summary><p>'
                            .UI::e(implode(' · ', (array)$report['detail'])).'</p></details>';
                    }
                } else {
                    echo '<p role="status">'.$t('svg_queued').' '.UI::link(Admin::url('studio',$base+['mediaId'=>$media]),
                        StudioText::raw('media_preview_refresh')).'</p>';
                }
                self::removed((array)($report['removed'] ?? []));
            }
        } elseif (!empty($passport['media']) && !in_array($row['status'],['quarantined','archived'],true)) {
            $current = $passport['media'];
            [$facts,$bytes] = Media::verifiedDerivative(Storage::configured(),['mime'=>$current['mime'],
                'original_hash'=>$current['source'],'derivative'=>json_encode($current,JSON_THROW_ON_ERROR)]);
            self::removed((array)($facts['removed'] ?? []));
            $ready = true;
        }
        if ($media > 0 && $record && $record['state'] !== 'rejected') {
            if ($ready) {
                echo $form.'>'.$token.'<input type="hidden" name="mediaId" value="'.$media.'">'
                    .'<button name="studio_action" value="media.reject">'.$t('media_reject').'</button></form>';
            } elseif ($queue && in_array($record['job_state'] ?? '', ['failed','cancelled'], true)) {
                echo $form.'>'.$token.'<input type="hidden" name="mediaId" value="'.$media.'">'
                    .'<button name="studio_action" value="media.reprocess_svg">'.$t('asset_recheck').$media.'</button></form>';
            }
        }
        if (!$ready) { echo '</section>'; return; }

        if ($editable) {
            $save = Admin::url('studio_v1',$base+($media ? ['mediaId'=>$media] : []));
            echo '<form class="atf-svg-settings" method="post" action="'.UI::e($save).'">'.$token
                .'<input name="type" type="hidden" value="'.UI::e($row['type'] ?? 'ornament').'">'
                .'<input name="resourceId" type="hidden" value="'.$resource.'">'
                .'<input name="resourceVersion" type="hidden" value="'.(int)($row['revision_no'] ?? 0).'">'
                .'<input name="mediaId" type="hidden" value="'.$media.'">';
            if (!$row) {
                echo '<label>'.$t('asset_id').' <input name="slug" required maxlength="96" pattern="[a-z][a-z0-9._\x2d]{0,95}"></label>';
            }
            foreach (['name','author','license','source'] as $key) {
                echo '<label>'.$t('asset_'.$key).' <input name="asset_'.$key.'" required maxlength="191" value="'.UI::e($passport[$key] ?? '').'"></label>';
            }
            echo '<label>'.$t('catalog_description').' <textarea name="description" maxlength="4096">'
                .UI::e($passport['description'] ?? '').'</textarea></label><label>'.$t('catalog_tags').' <input name="tags" maxlength="512" value="'
                .UI::e(implode(', ',(array)($passport['tags'] ?? []))).'"></label><fieldset><legend>'.$t('svg_placement').'</legend>';
            foreach (Decoration::OPTIONS+['role'=>Decoration::ROLES,'rotate'=>[0,90,180,270]] as $key=>$values) {
                echo '<label>'.$t('svg_'.$key).' <select name="decor_'.$key.'">';
                foreach ($values as $value) {
                    $label = $key === 'rotate' ? (string)$value.'°' : $t('svg_'.$key.'_'.$value);
                    echo '<option value="'.UI::e((string)$value).'"'.($settings[$key] === $value ? ' selected' : '').'>'.$label.'</option>';
                }
                echo '</select></label>';
            }
            foreach (Decoration::NUMBERS as $key=>[$min,$max]) {
                if ($key === 'rotate') continue;
                echo '<label>'.$t('svg_'.$key).' <input name="decor_'.$key.'" type="number" required min="'.$min.'" max="'.$max.'" value="'.$settings[$key].'"></label>';
            }
            echo '<label>'.$t('svg_color').' <input name="decor_color" type="color" value="'.UI::e($settings['color']).'"></label></fieldset>'
                .'<button name="studio_action" value="'.($row ? 'asset.append' : 'asset.create').'">'.$t('svg_save').'</button></form>';
        }
        if (StudioV1::allowed('preview')) self::preview($facts,$bytes,$settings);
        echo '</section>';
    }

    private static function removed(array $removed): void
    {
        if (!$removed) return;
        echo '<ul>';
        foreach (['doctype','title','desc','metadata','comment'] as $kind) {
            if (!empty($removed[$kind])) echo '<li>'.StudioText::label('svg_removed_'.$kind).' · '.(int)$removed[$kind].'</li>';
        }
        echo '</ul>';
    }

    private static function preview(array $facts,string $bytes,array $settings): void
    {
        VisualContract::loadStudioOwners();
        $t = [StudioText::class,'label'];
        $box = $facts['geometry']['viewBox'];
        $symbol = 'data:image/svg+xml;base64,'.base64_encode($bytes);
        $samples = [];
        foreach (['default','focus','disabled'] as $state) {
            $body = VisualContract::preview(VisualContract::FORUM_CARD,'default','default',$state);
            if ($body === '') $body = VisualContract::preview('atf.studio.card','default','default',$state);
            $samples[$state] = $body;
        }
        $css = file_get_contents(dirname(__DIR__,2).'/assets/studio-visual.css');
        if (!is_string($css) || stripos($css,'</style') !== false) throw new \DomainException('atf.preview_css');
        $css .= '
            body{margin:0;font:14px system-ui,sans-serif} [hidden]{display:none!important}
            .stage{box-sizing:border-box;position:relative;width:100%;height:232px;display:grid;place-items:center;overflow:hidden}
            .stage[data-bg="transparent"]{background:repeating-conic-gradient(#b5bac1 0% 25%,#f3f5f8 0% 50%) 0 0/18px 18px}
            .art{position:absolute;line-height:0;pointer-events:none}
            .art svg{width:100%;height:100%;display:block}.art i{position:absolute;inset:0;mask-size:contain;mask-position:center;mask-repeat:no-repeat}
            .art[data-solid] svg{opacity:0}.art:not([data-solid]) i{display:none}
            .safe{position:absolute;pointer-events:none;border:1px dashed #268b80}
            .component{width:88%;background:#293344;color:#fff;border-radius:8px;padding:12px;box-sizing:border-box}
        ';
        $art = '<div class="art" data-svg-art><i style="mask-image:url('.$symbol.')"></i>'.SvgInspector::instance($bytes).'</div>';
        $doc = '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; img-src data:; style-src &apos;unsafe-inline&apos;">'
            .'<style>'.$css.'</style><body class="atf-active"><div class="stage" data-svg-stage data-bg="transparent">';
        foreach ($samples as $state=>$sample) $doc .= '<div class="component" data-svg-state="'.$state.'" hidden>'.$sample.'</div>';
        $doc .= '<div class="safe" data-svg-safe></div>'.$art.'</div></body>';
        echo '<section data-svg-preview data-svg-box="'.UI::e(json_encode($box,JSON_THROW_ON_ERROR)).'" data-svg-placement="'
            .UI::e(json_encode($settings,JSON_THROW_ON_ERROR)).'"><h3>'.$t('svg_preview').'</h3>'
            .'<p>viewBox · '.UI::e(implode(' ', $box)).' · '.$t('svg_id_check').'</p><div class="atf-svg-tools">';
        foreach (['background'=>['transparent','light','dark','custom'],'scene'=>['isolated','component'],
            'state'=>['default','focus','disabled'],'viewport'=>['320','480','768','1024']] as $setting=>$options) {
            echo '<label>'.$t('svg_'.$setting).' <select data-svg-control="'.$setting.'">';
            foreach ($options as $value) echo '<option value="'.$value.'">'.($setting === 'viewport' ? $value.' px' : $t('svg_'.$setting.'_'.$value)).'</option>';
            echo '</select></label>';
        }
        echo '<label>'.$t('svg_custom_background').' <input type="color" data-svg-control="custom" value="#384864"></label></div>'
            .'<iframe sandbox="allow-same-origin" data-svg-frame title="'.$t('svg_preview').'" srcdoc="'.UI::e($doc).'"></iframe>'
            .'<output aria-live="polite" data-svg-result data-bounds="'.$t('svg_bounds_result').'" data-clipped="'.$t('svg_clipped')
            .'" data-visual="'.$t('svg_visual_check').'" data-overlap="'.$t('svg_overlap').'" data-fit="'.$t('svg_fit')
            .'" data-source-clip="'.$t('svg_source_clip').'" data-empty="'.$t('svg_no_bounds').'"></output></section>';
    }
}
