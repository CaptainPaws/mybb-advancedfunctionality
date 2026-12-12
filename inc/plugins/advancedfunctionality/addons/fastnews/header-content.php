<?php
if (!defined('IN_MYBB')) die('No direct access');

require_once __DIR__.'/header-panel.php';

/** The AF upgrade adopts the original settings row without rewriting its value. */
function af_fastnews_header_migrate(): void
{
    global $db;

    $current = $db->fetch_array($db->simple_select('settings', 'sid', "name='af_fastnews_header_config'", ['limit'=>1]));
    if ($current) return;

    $legacy = $db->fetch_array($db->simple_select('settings', 'sid', "name='af_atf_header_config'", ['limit'=>1, 'order_by'=>'sid']));
    $gid = af_fastnews_ensure_group('AF: Быстрые новости', 'Настройки Advanced FastNews');
    $title = 'Шапка форума';
    $description = 'Редактируется во вкладке «Шапка форума» Advanced FastNews.';
    if ($legacy) {
        $db->update_query('settings', [
            'name'=>'af_fastnews_header_config', 'gid'=>$gid, 'disporder'=>3,
            'title'=>$db->escape_string($title), 'description'=>$db->escape_string($description),
        ], "sid=".(int)$legacy['sid']." AND name='af_atf_header_config'");
    } else {
        af_ensure_setting('af_fastnews', 'af_fastnews_header_config', $title, $description, 'textarea', '', 3);
    }

    af_rebuild_and_reload_settings();
}

/** The provider returns structured content; ATF owns the sole public renderer. */
function af_fastnews_header_content(): array
{
    global $mybb;
    $stored = json_decode((string)($mybb->settings['af_fastnews_header_config'] ?? $mybb->settings['af_atf_header_config'] ?? ''), true);
    return af_forum_header_validate(is_array($stored) ? $stored : [])[0]
        + ['panel'=>af_fastnews_panel_config($stored['panel'] ?? null)];
}
