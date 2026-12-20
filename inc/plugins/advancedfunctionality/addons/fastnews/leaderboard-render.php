<?php
if (!defined('IN_MYBB')) die('No direct access');

/** Use the active application contract, and publish only existing sheets of public accepted threads. */
function af_fastnews_leaderboard_characters(array $rows, bool $portraits, bool $guestPreview): array
{
    global $db, $mybb;
    if (empty($mybb->settings['af_charactersheets_enabled']) || empty($mybb->settings['af_characterworkflow_enabled'])) return [];
    foreach (['characterworkflow/characterworkflow.php', 'charactersheets/charactersheets.php'] as $component) {
        $file = dirname(__DIR__).'/'.$component;
        if (!is_file($file) || !is_readable($file)) return [];
        require_once $file;
    }
    if (!function_exists('af_characterworkflow_preload_active_applications')
        || !function_exists('af_charactersheets_require_modules')
        || !defined('AF_CS_SHEETS_TABLE') || !$db->table_exists(AF_CS_SHEETS_TABLE)) return [];
    af_charactersheets_require_modules(['frontend']);
    if ($portraits) af_charactersheets_require_modules(['bootstrap']);

    $uids = array_column($rows, 'id');
    af_characterworkflow_preload_active_applications($uids);
    $applications = [];
    foreach ($uids as $uid) {
        $context = af_characterworkflow_resolve_active_application($uid);
        $relation = $context['relation'] ?? [];
        if (!empty($relation['accepted']) && !empty($relation['sheet_created']) && !empty($relation['sheet_slug'])) {
            $applications[(int)$context['tid']] = ['uid'=>$uid, 'slug'=>$relation['sheet_slug']];
        }
    }
    if (!$applications) return [];

    $tids = implode(',', array_keys($applications));
    $query = $db->query("SELECT t.tid,t.fid,t.uid,s.slug FROM ".TABLE_PREFIX."threads t
        INNER JOIN ".TABLE_PREFIX.AF_CS_SHEETS_TABLE." s ON s.tid=t.tid AND s.uid=t.uid
        WHERE t.tid IN ($tids) AND t.visible=1 AND t.closed NOT LIKE 'moved|%'");
    if (!$query) return [];
    $verified = [];
    $forums = [];
    while ($row = $db->fetch_array($query)) {
        $tid = (int)$row['tid'];
        if ($applications[$tid]['uid'] === (int)$row['uid'] && $applications[$tid]['slug'] === $row['slug']) {
            $verified[$tid] = $row;
            $forums[] = (int)$row['fid'];
        }
    }
    if (!$verified) return [];
    $public = af_activity_statistics_forums(['forums'=>$forums, 'include_children'=>false], 'public', !$guestPreview);
    $verified = array_filter($verified, static fn(array $row): bool => in_array((int)$row['fid'], $public, true));
    $fields = $portraits ? af_charactersheets_get_atf_fields_map(array_keys($verified)) : [];

    $characters = [];
    foreach ($verified as $tid => $row) {
        $portrait = isset($fields[$tid]) ? af_charactersheets_get_portrait_url(af_charactersheets_index_fields($fields[$tid])) : '';
        if (empty($mybb->settings['allowremoteavatars']) && str_contains($portrait, '://')) $portrait = '';
        $characters[(int)$row['uid']] = [
            'url'=>af_forum_header_url(af_charactersheets_url(['slug'=>$row['slug']])),
            'avatar'=>af_forum_header_url($portrait),
        ];
    }
    return $characters;
}

function af_fastnews_render_leaderboard(array $settings, bool $guestPreview, ?array $preparedPreview = null): string
{
    $prepared = defined('IN_ADMINCP') && $preparedPreview !== null;
    $snapshot = $prepared ? $preparedPreview : af_fastnews_leaderboard_snapshot($settings, $guestPreview);
    if (empty($snapshot['rows'])) return '';

    $e = 'af_fastnews_panel_escape';
    $t = 'af_fastnews_lang';
    $limit = $settings['layout'] === 'podium' ? min(3, $settings['limit']) : $settings['limit'];
    $rows = array_slice($snapshot['rows'], 0, $limit);
    $characters = !$prepared && ($settings['link'] === 'character' || $settings['avatar'] === 'character')
        ? af_fastnews_leaderboard_characters($rows, $settings['avatar'] === 'character', $guestPreview) : [];
    $html = '';
    foreach ($rows as $row) {
        $character = $characters[$row['id']] ?? [];
        $link = match ($settings['link']) {
            'profile'=>$row['url'],
            'character'=>$character['url'] ?? $row['url'],
            default=>null,
        };
        $avatar = match ($settings['avatar']) {
            'account'=>af_fastnews_panel_avatar($row['avatar'] ?? ''),
            'character'=>af_fastnews_panel_avatar(($character['avatar'] ?? '') ?: ($row['avatar'] ?? '')),
            default=>'',
        };
        $identity = $avatar.($settings['show_name'] ? '<span>'.$e($row['name']).'</span>' : '');
        if ($link !== null) {
            $label = $t(!empty($character['url']) && $settings['link'] === 'character' ? 'leaderboard_character_card' : 'leaderboard_profile');
            $identity = '<a class="af-fastnews-leaderboard__identity" href="'.$e(af_fastnews_panel_absolute($link)).'"'
                .($settings['show_name'] ? '' : ' aria-label="'.$e($label).'"').'>'.$identity.($identity === '' ? $e($label) : '').'</a>';
        } elseif ($identity !== '') {
            $identity = '<div class="af-fastnews-leaderboard__identity">'.$identity.'</div>';
        }
        $position = $settings['show_position'] ? '<span class="af-fastnews-leaderboard__position">'
            .$e($t('leaderboard_position', $row['position'])).'</span>' : '';
        $value = $settings['show_value'] ? '<span class="af-fastnews-leaderboard__value">'
            .$e($t('leaderboard_value', my_number_format($row['value']))).'</span>' : '';
        if ($position.$identity.$value !== '') $html .= '<li>'.$position.$identity.$value.'</li>';
    }
    if ($html === '') return '';

    $metadata = [];
    if ($settings['show_period']) {
        $period = $settings['period'] === 'custom' ? $settings['start'].' – '.$settings['end']
            : $t('leaderboard_'.$settings['period']);
        $metadata[] = $t('leaderboard_period_value', $period);
    }
    if ($settings['show_updated']) $metadata[] = $t('leaderboard_updated_at', my_date('Y-m-d H:i', $snapshot['updated_at']));
    return ($metadata ? '<p class="af-fastnews-leaderboard__meta">'.$e(implode(' · ', $metadata)).'</p>' : '')
        .'<ol class="af-fastnews-leaderboard" data-afn-leaderboard="'.$e($settings['layout']).'" role="list"'
        .($settings['layout'] === 'scroll' ? ' tabindex="0" aria-label="'.$e($t('leaderboard')).'"' : '').'>'.$html.'</ol>';
}
