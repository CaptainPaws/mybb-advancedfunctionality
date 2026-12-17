<?php
if (!defined('IN_MYBB')) die('No direct access');

require_once __DIR__.'/activity-statistics.php';

function af_fastnews_leaderboard_choices(): array
{
    $t = 'af_fastnews_lang';
    $sources = [];
    foreach (af_activity_statistics_sources() as $id => $source) {
        $sources[$id] = match ($id) {
            'game_posts' => $t('leaderboard_game_posts'),
            'non_game_posts' => $t('leaderboard_non_game_posts'),
            default => (string)($source['label'] ?? $id),
        };
    }
    return [
        'source'=>$sources,
        'period'=>['all'=>$t('leaderboard_all'), 'today'=>$t('leaderboard_today'), 'week'=>$t('leaderboard_week'),
            'month'=>$t('leaderboard_month'), 'custom'=>$t('leaderboard_custom')],
        'participant'=>['account'=>$t('leaderboard_account'), 'main_account'=>$t('leaderboard_main_account')],
        'avatar'=>['account'=>$t('leaderboard_account_avatar'), 'character'=>$t('leaderboard_character_avatar'), 'none'=>$t('hide')],
        'link'=>['profile'=>$t('leaderboard_profile'), 'character'=>$t('leaderboard_character_card'), 'none'=>$t('hide')],
        'layout'=>['portraits'=>$t('leaderboard_portraits'), 'podium'=>$t('leaderboard_podium'), 'cards'=>$t('card'),
            'list'=>$t('nav_list'), 'scroll'=>$t('nav_scroll')],
    ];
}

function af_fastnews_leaderboard_settings(array $input): array
{
    $out = [
        'source'=>'game_posts', 'period'=>'all', 'participant'=>'account', 'avatar'=>'account', 'link'=>'profile',
        'layout'=>'portraits', 'limit'=>3, 'forums'=>[], 'include_children'=>true,
        'start'=>'', 'end'=>'', 'show_position'=>true, 'show_value'=>true, 'show_name'=>true,
        'show_period'=>false, 'show_updated'=>false,
    ];
    $invalid = static fn() => new InvalidArgumentException(af_fastnews_lang('leaderboard_invalid'));
    foreach (['period'=>['all','today','week','month','custom'], 'participant'=>['account','main_account'],
        'avatar'=>['account','character','none'], 'link'=>['profile','character','none'],
        'layout'=>['portraits','podium','cards','list','scroll']] as $key => $allowed) {
        if (!array_key_exists($key, $input)) continue;
        if (!in_array($input[$key], $allowed, true)) throw $invalid();
        $out[$key] = $input[$key];
    }
    if (isset($input['source'])) {
        // A disabled optional provider must not invalidate a saved header.
        if (!is_string($input['source']) || !preg_match('/^[a-z][a-z0-9_]{0,47}$/D', $input['source'])) throw $invalid();
        $out['source'] = $input['source'];
    }
    if (isset($input['limit'])) {
        if (!is_scalar($input['limit']) || !preg_match('/^(?:[1-9]|10)$/D', (string)$input['limit'])) throw $invalid();
        $out['limit'] = (int)$input['limit'];
    }
    if (isset($input['forums'])) {
        if (!is_array($input['forums'])) throw $invalid();
        $out['forums'] = af_activity_statistics_ids($input['forums']);
        foreach ($input['forums'] as $fid) {
            if ((!is_int($fid) && !is_string($fid)) || !preg_match('/^[1-9][0-9]{0,9}$/D', trim((string)$fid))) throw $invalid();
        }
    }
    foreach (['include_children','show_position','show_value','show_name','show_period','show_updated'] as $key) {
        if (array_key_exists($key, $input)) $out[$key] = in_array($input[$key], [true, '1', 1], true);
    }
    foreach (['start','end'] as $key) {
        $date = $input[$key] ?? '';
        if (!is_string($date) || ($date !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) || $parts[1] < 1970))) throw $invalid();
        $out[$key] = $date;
    }
    if ($out['period'] === 'custom' && ($out['start'] === '' || $out['end'] === '' || $out['start'] > $out['end'])) throw $invalid();
    return $out;
}

function af_fastnews_leaderboard_board(array $settings): array
{
    $board = array_intersect_key($settings, array_flip(['source','period','participant','forums','include_children','limit']));
    if (!$board['forums']) {
        $board['forums'] = af_activity_statistics_boards()[$board['source']]['forums'] ?? [];
    }
    if ($settings['period'] === 'custom') {
        $zone = af_activity_statistics_timezone([]);
        $board['start'] = max(0, (new DateTimeImmutable($settings['start'], $zone))->getTimestamp());
        $board['end'] = (new DateTimeImmutable($settings['end'], $zone))->modify('+1 day')->getTimestamp();
    }
    // A presentation-only edit can reuse the existing data snapshot.
    return ['lb_'.substr(hash('sha256', json_encode($board, JSON_THROW_ON_ERROR)), 0, 40), $board];
}

/** Only the refresh worker reads both compositions. Public rendering uses its own header. */
function af_fastnews_activity_headers(): array
{
    $published = af_fastnews_header_content();
    try {
        $draft = af_fastnews_header_draft()['data']['header'];
    } catch (RuntimeException) {
        $draft = [];
    }
    return [$published, $draft];
}

function af_fastnews_leaderboard_boards(array $headers): array
{
    $boards = [];
    foreach ($headers as $header) {
        foreach ($header['panel']['blocks'] ?? [] as $block) {
            if ($block['type'] !== 'leaderboard') continue;
            [$id, $board] = af_fastnews_leaderboard_board($block['leaderboard']);
            $boards[$id] = $board;
        }
    }
    return $boards;
}

function af_fastnews_leaderboard_snapshot(array $settings, bool $guestPreview = false): ?array
{
    [$id, $board] = af_fastnews_leaderboard_board($settings);
    return af_activity_statistics_read_board($id, $board, $guestPreview);
}
