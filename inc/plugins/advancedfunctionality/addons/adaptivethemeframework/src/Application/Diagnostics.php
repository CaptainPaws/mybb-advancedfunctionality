<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_Adaptivethemeframework as Admin;
use AF_Admin_UI as UI;
use ATF\Infrastructure\Operations;
use ATF\Infrastructure\QueueReadiness;
use ATF\Infrastructure\StudioSchema;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Infrastructure/QueueReadiness.php';
require_once dirname(__DIR__).'/Infrastructure/Operations.php';

final class Diagnostics
{
    private static function message(string $code): string
    {
        global $lang;
        $key = str_replace('atf.', 'atf_studio_reason_', $code);
        $label = $lang->{$key} ?? '';
        return UI::e($label !== '' ? $label.' ('.$code.')' : $code);
    }

    public static function render(object $db, object $mybb): void
    {
        global $lang;
        if (!StudioV1::allowed('security')) return;
        $schemaEnabled = defined('ATF_STUDIO_SCHEMA_ENABLED') && ATF_STUDIO_SCHEMA_ENABLED === true;
        $operations = new Operations($db);
        if ($schemaEnabled && $mybb->request_method === 'post') {
            $action = $mybb->get_input('studio_action');
            if ($mybb->get_input('my_post_key') === '' || !verify_post_check($mybb->get_input('my_post_key'), true)) {
                echo '<p role="alert">'.UI::e($lang->access_denied).'</p>';
            } else {
                try {
                    if ($action === 'studio.upgrade') {
                        if (!af_atf_studio_upgrade()) throw new \DomainException('atf.queue_schema');
                        echo '<p role="status">'.UI::e($lang->atf_studio_upgrade_done).'</p>';
                    } elseif ($action === 'studio.inspect') {
                        $uid = (int)$mybb->user['uid'];
                        $request = $mybb->get_input('request');
                        if (!preg_match('/^[a-f0-9]{32}$/D', $request)) throw new \DomainException('atf.invalid_operation');
                        $id = $operations->enqueue('inspect_schema', $uid, $uid, hash('sha256', 'inspect_schema'), $request);
                        echo '<p role="status">'.UI::e($lang->atf_studio_queued).' #'.$id.'</p>';
                    }
                } catch (\AF_Task_Sync_Failure $error) {
                    echo '<p role="alert">'.UI::e($error->getMessage()).'</p>';
                } catch (\DomainException $error) {
                    echo '<p role="alert">'.self::message($error->getMessage()).'</p>';
                } catch (\Throwable $error) {
                    $id = bin2hex(random_bytes(12));
                    error_log('[ATF] '.$id.' '.$error::class);
                    echo '<p role="alert">'.UI::e($lang->atf_studio_load_error).' '.$id.'</p>';
                }
            }
        }
        $missing = $schemaEnabled ? StudioSchema::missing($db) : [];
        $queue = QueueReadiness::inspect($db, $missing);
        $date = static fn(int $time): string => $time ? gmdate('Y-m-d H:i:s', $time).' UTC' : '—';
        echo '<p>'.UI::e($queue['issues'] ? $lang->atf_studio_queue_blocked : $lang->atf_studio_queue_ready).'</p>';
        foreach ($queue['issues'] as $issue) echo '<p role="alert">'.self::message($issue).'</p>';
        if ($missing) echo '<p>'.UI::e(implode(', ', $missing)).'</p>';
        echo '<dl><dt>'.UI::e($lang->atf_studio_worker_flag).'</dt><dd>'.UI::e($queue['flag']).'</dd>'
            .'<dt>'.UI::e($lang->atf_studio_worker_read).'</dt><dd>'.$date($queue['read']).'</dd>'
            .'<dt>'.UI::e($lang->atf_studio_worker_last).'</dt><dd>'.$date($queue['last']).'</dd>'
            .'<dt>'.UI::e($lang->atf_studio_worker_next).'</dt><dd>'.$date($queue['next']).'</dd></dl>';
        if (check_admin_permissions(['module'=>'tools', 'action'=>'tasks'], false)) {
            echo UI::link('index.php?module=tools-tasks', $lang->atf_studio_tasks).' ';
        }
        $groupId = af_find_gid(Operations::SETTINGS_GROUP);
        if ($groupId > 0 && check_admin_permissions(['module'=>'config', 'action'=>'settings'], false)) {
            echo UI::link('index.php?module=config-settings&action=change&gid='.$groupId, $lang->atf_studio_limits_link);
        }
        if (!$schemaEnabled) return;
        echo '<form method="post" action="'.UI::e(Admin::url('studio_diagnostics')).'">
            <input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">
            <input type="hidden" name="request" value="'.bin2hex(random_bytes(16)).'">
            <button name="studio_action" value="studio.upgrade">'.UI::e($lang->atf_studio_upgrade).'</button> ';
        if (!$queue['issues']) {
            echo '<button name="studio_action" value="studio.inspect">'.UI::e($lang->atf_studio_inspect).'</button>';
        }
        echo '</form>';
        if ($missing) return;
        try {
            $counts = $operations->metrics();
            $rows = $operations->recent();
            echo '<p>'.UI::e(json_encode($counts, JSON_THROW_ON_ERROR)).'</p>';
            $table = new \Table;
            foreach (['job', 'state', 'attempts', 'duration', 'diagnostic_id', 'reason'] as $column) {
                $label = 'atf_studio_column_'.$column;
                $table->construct_header(UI::e($lang->{$label}));
            }
            foreach ($rows as $row) {
                $table->construct_cell(UI::e('#'.$row['id'].' '.$row['kind']));
                foreach (['state', 'attempts', 'duration', 'diagnostic_id'] as $column) {
                    $key = 'atf_studio_state_'.$row[$column];
                    $table->construct_cell(UI::e((string)($column === 'state' ? ($lang->{$key} ?? $row[$column]) : $row[$column])));
                }
                $table->construct_cell(self::message((string)($row['reason'] ?? '')));
                $table->construct_row();
            }
            $table->output(UI::e($lang->atf_studio_recent));
        } catch (\Throwable $error) {
            $id = bin2hex(random_bytes(12));
            error_log('[ATF] '.$id.' queue_metrics');
            echo '<p role="alert">'.UI::e($lang->atf_studio_load_error).' '.$id.'</p>';
        }
    }
}
