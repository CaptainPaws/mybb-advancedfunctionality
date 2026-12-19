<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Build\ArtifactVerifier;
use ATF\Infrastructure\Storage;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

final class Expert
{
    public static function render(object $db, array $row, string $form, string $hidden): void
    {
        if (!StudioV1::enabled('expert_mode_enabled')) return;
        if (StudioV1::allowed('templates') && StudioV1::allowed('assets')) {
            echo $form.' enctype="multipart/form-data">'.$hidden.'<fieldset><legend>SVG · карантин</legend>
                <input type="file" name="media" required accept="image/svg+xml">
                <button name="studio_action" value="media.submit">Отправить на проверку</button></fieldset></form>';
        }
        if (!StudioV1::allowed('css') || !$db->table_exists('af_atf_build_artifacts')) return;
        $id = (int)$row['id'];
        $p = TABLE_PREFIX;
        $query = $db->write_query("SELECT a.* FROM {$p}af_atf_build_artifacts a
            JOIN {$p}af_atf_operations o ON o.id=a.operation_id AND o.state='done' AND o.kind='compile_snapshot'
            WHERE a.snapshot_id={$id} ORDER BY a.operation_id DESC LIMIT 1", true);
        if (!$query || !($record = $db->fetch_array($query))) return;
        require_once dirname(__DIR__).'/Build/ArtifactVerifier.php';
        $verified = (new ArtifactVerifier(Storage::configured()))->verify($record);
        echo '<details><summary>CSS · '.UI::e($verified['hash']).'</summary>
            <textarea readonly rows="16" cols="90" aria-label="CSS сборки">'.UI::e($verified['css']).'</textarea></details>';
    }
}
