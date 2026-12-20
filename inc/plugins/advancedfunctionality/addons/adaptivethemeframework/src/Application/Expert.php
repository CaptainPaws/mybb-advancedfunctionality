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
    public static function render(object $db, array $row, string $form, string $hidden, ?object $resolved): void
    {
        $t = [StudioText::class, 'label'];
        if (!StudioV1::enabled('expert_mode_enabled')) return;
        if (StudioV1::allowed('templates') && StudioV1::allowed('assets')
            && defined('ATF_MEDIA_ENABLED') && ATF_MEDIA_ENABLED === true) {
            echo $form.' enctype="multipart/form-data">'.$hidden.'<fieldset><legend>'.$t('expert_quarantine').'</legend>
                <input type="file" name="media" required accept="image/svg+xml">
                <button name="studio_action" value="media.submit">'.$t('expert_inspect').'</button></fieldset></form>';
        }
        if (StudioV1::allowed('templates') && StudioV1::allowed('assets')
            && defined('ATF_MEDIA_ENABLED') && ATF_MEDIA_ENABLED === true) {
            echo $form.'>'.$hidden.'<fieldset><legend>'.$t('expert_source').'</legend>
                <textarea name="svgSource" aria-label="'.$t('expert_code').'" required maxlength="524288" rows="10" cols="75" spellcheck="false"></textarea>
                <button name="studio_action" value="media.source">'.$t('expert_submit').'</button></fieldset></form>';
        }
        if ($row['state'] === 'draft' && StudioV1::allowed('templates') && StudioV1::allowed('edit')) {
            require_once dirname(__DIR__).'/Components/VisualContract.php';
            foreach (\ATF\Components\VisualContract::catalog() as $id=>$entry) {
                $contract = $entry['contract'];
                if (!$entry['active'] || $contract['criticality'] !== 'presentation' || $contract['type'] === 'primitive') continue;
                $slots = $resolved->templates->$id->slots ?? array_keys($contract['slots']);
                if ($id === 'atf.studio.card' && count($slots) === 3 && !in_array('actions', $slots, true)) {
                    $slots[] = 'actions';
                }
                echo $form.'>'.$hidden.'<fieldset><legend>'.$t('expert_template').' · '.UI::e($id).'</legend>
                    <input type="hidden" name="component" value="'.UI::e($id).'">
                    <label>'.$t('expert_slots').' <textarea name="slots" required rows="4" cols="60">'
                    .UI::e(json_encode($slots, JSON_THROW_ON_ERROR)).'</textarea></label>
                    <button name="studio_action" value="families.template">'.$t('expert_save').'</button></fieldset></form>';
            }
        }
        if (!StudioV1::allowed('css') || !$db->table_exists('af_atf_build_artifacts')) return;
        $id = (int)$row['id'];
        $p = TABLE_PREFIX;
        $query = $db->write_query("SELECT a.* FROM {$p}af_atf_build_artifacts a
            JOIN {$p}af_atf_operations o ON o.id=a.operation_id AND o.state='done' AND o.kind='compile_snapshot'
            WHERE a.snapshot_id={$id} ORDER BY a.operation_id DESC LIMIT 1", true);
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
            <textarea readonly rows="16" cols="90" aria-label="'.$t('expert_css').'">'.UI::e($verified['css']).'</textarea></details>';
    }
}
