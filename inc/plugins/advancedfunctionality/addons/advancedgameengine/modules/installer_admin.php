<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/installer.php';

final class AF_AGE_InstallerAdmin
{
    public static function render(string $url, array $labels, bool $post): void
    {
        global $mybb;

        AF_AGE_AdminUI::panel($labels, 'installer_heading', 'installation');
        $state = AF_AGE_Installer::dispatch('status');
        $result = [];
        if ($post) {
            $input = ['csrf' => $_POST['my_post_key'] ?? null, 'operation' => $_POST['installer_operation'] ?? null,
                'source' => $_POST['installer_source'] ?? null, 'tag' => $_POST['installer_tag'] ?? null];
            $action = $_POST['installer_action'] ?? null;
            $upload = $_FILES['installer_zip'] ?? null;
            $result = is_string($action) && in_array($action, ['list', 'begin', 'advance', 'cancel'], true)
                ? AF_AGE_Installer::dispatch($action, $input, is_array($upload) ? $upload : [])
                : ['code' => 'INSTALL_UPLOAD'];
            echo '<p role="status">'.AF_AGE_AdminUI::t($labels,
                isset($labels[$result['code']]) ? $result['code'] : 'INSTALL_UNAVAILABLE').'</p>';
            $state = AF_AGE_Installer::dispatch('status');
        }
        $code = $state['code'];
        if (!$post || $code !== ($result['code'] ?? null)) {
            echo '<p>'.AF_AGE_AdminUI::t($labels, isset($labels[$code]) ? $code : 'INSTALL_UNAVAILABLE').'</p>';
        }
        if (!AF_AGE_Acl::allows('engine.install') || !isset($state['stage']) || $state['stage'] === 'INSTALLED') {
            echo '</section>';
            return;
        }
        $start = '<form method="post" enctype="multipart/form-data" action="'.AF_AGE_AdminUI::e($url).'">'
            .'<input type="hidden" name="my_post_key" value="'.AF_AGE_AdminUI::e($mybb->post_code).'">';
        if (in_array($state['stage'], ['IDLE', 'CANCELLED'], true)) {
            echo $start.'<button class="af-age-button" type="submit" name="installer_action" value="list">'
                .AF_AGE_AdminUI::t($labels, 'installer_list').'</button></form>';
            foreach ($result['releases'] ?? [] as $release) {
                $tag = AF_AGE_AdminUI::e($release['tag']);
                if (!$release['complete']) {
                    echo '<p>'.$tag.' · '.AF_AGE_AdminUI::t($labels, 'INSTALL_ASSETS').'</p>';
                    continue;
                }
                echo $start.'<input type="hidden" name="installer_source" value="online">'
                    .'<input type="hidden" name="installer_tag" value="'.$tag.'">'
                    .'<button class="af-age-button" type="submit" name="installer_action" value="begin">'
                    .AF_AGE_AdminUI::t($labels, 'installer_online').' '.$tag.'</button></form>';
            }
            echo $start.'<input type="hidden" name="installer_source" value="offline">';
            self::upload($labels);
            echo '<button class="af-age-button af-age-primary" type="submit" name="installer_action" value="begin">'
                .AF_AGE_AdminUI::t($labels, 'installer_import').'</button></form>';
        } else {
            echo $start.'<input type="hidden" name="installer_operation" value="'.AF_AGE_AdminUI::e($state['operation']).'">';
            if ($state['source'] === 'offline' && $state['stage'] === 'ACQUIRING') {
                self::upload($labels);
            }
            if ($state['stage'] !== 'RESERVED') {
                echo '<button class="af-age-button af-age-primary" type="submit" name="installer_action" value="advance">'
                    .AF_AGE_AdminUI::t($labels, 'installer_continue').'</button> ';
            }
            if (in_array($state['stage'], ['RESERVED', 'ACQUIRING', 'STAGED', 'VERIFIED'], true)) {
                echo '<button class="af-age-button" type="submit" name="installer_action" value="cancel">'
                    .AF_AGE_AdminUI::t($labels, 'installer_cancel').'</button>';
            }
            echo '</form>';
        }
        echo '</section>';
    }

    private static function upload(array $labels): void
    {
        echo '<label>'.AF_AGE_AdminUI::t($labels, 'installer_zip')
            .' <input type="file" name="installer_zip" accept=".zip,application/zip"></label> ';
    }
}
