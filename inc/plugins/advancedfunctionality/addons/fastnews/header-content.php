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

/** Decode an existing setting without accepting a scalar, list or double-encoded object. */
function af_fastnews_decode_header_config(string $raw): array
{
    if ($raw === '') return [];
    if (!str_starts_with(ltrim($raw), '{')) {
        throw new UnexpectedValueException('Ожидался объект JSON конфигурации шапки.');
    }
    return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
}

/** The provider returns structured content; ATF owns the sole public renderer. */
function af_fastnews_header_content(): array
{
    global $mybb;
    $raw = $mybb->settings['af_fastnews_header_config'] ?? $mybb->settings['af_atf_header_config'] ?? '';
    if (!is_string($raw)) throw new UnexpectedValueException('Недопустимый тип конфигурации шапки.');
    $stored = af_fastnews_decode_header_config($raw);
    [$header, $errors] = af_forum_header_validate($stored);
    if ($errors) throw new UnexpectedValueException('Конфигурация шапки не прошла проверку.');
    $panel = af_fastnews_panel_config($stored['panel'] ?? null);
    if (isset($stored['panel']) && $panel === null) {
        throw new UnexpectedValueException('Неизвестная структура конструктора шапки.');
    }
    return $header + ['panel'=>$panel];
}
