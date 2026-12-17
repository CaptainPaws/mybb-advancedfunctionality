<?php
if (!defined('IN_MYBB')) die('No direct access');

require_once dirname(__DIR__, 2).'/forum-header.php';
require_once __DIR__.'/header-composition.php';
require_once __DIR__.'/leaderboard.php';
require_once __DIR__.'/featured-game-post.php';

function af_fastnews_panel_types(): array
{
    return [
        'banner'=>af_fastnews_lang('hdr_main_banner'), 'text'=>af_fastnews_lang('text'), 'news'=>af_fastnews_lang('hdr_news_block'),
        'leaderboard'=>af_fastnews_lang('leaderboard'), 'post'=>af_fastnews_lang('hdr_featured_post'), 'links'=>af_fastnews_lang('hdr_quick_links'), 'staff'=>af_fastnews_lang('hdr_staff'),
        'promo'=>af_fastnews_lang('hdr_promo_banner'), 'status'=>af_fastnews_lang('hdr_status_block'),
    ];
}

function af_fastnews_panel_widths(): array
{
    return [12=>af_fastnews_lang('full_width'), 6=>af_fastnews_lang('hdr_half'), 4=>af_fastnews_lang('hdr_third'), 8=>af_fastnews_lang('hdr_two_thirds'), 3=>af_fastnews_lang('hdr_quarter')];
}

function af_fastnews_panel_news_modes(): array
{
    return [
        'single'=>af_fastnews_lang('hdr_news_single'),
        'list'=>af_fastnews_lang('hdr_news_list'),
        'compact'=>af_fastnews_lang('hdr_news_compact'),
    ];
}

function af_fastnews_panel_announcement_has_content(array $entry): bool
{
    return $entry['title'] !== '' || $entry['params']['text'] !== '' || $entry['params']['image'] !== '';
}

function af_fastnews_navigation_choices(): array
{
    $t = 'af_fastnews_lang';
    return [
        'mode'=>['grid'=>$t('nav_grid'), 'row'=>$t('nav_row'), 'list'=>$t('nav_list'), 'scroll'=>$t('nav_scroll'),
            'menu'=>$t('nav_menu'), 'panel'=>$t('nav_panel')],
        'align'=>['start'=>$t('start'), 'center'=>$t('center'), 'end'=>$t('end')],
        'container'=>['transparent'=>$t('transparent'), 'surface'=>$t('surface')],
        'item_style'=>['inherit'=>$t('inherit')] + af_forum_header_link_styles(),
        'direction'=>['auto'=>$t('automatic'), 'down'=>$t('nav_down'), 'up'=>$t('nav_up')],
    ];
}

function af_fastnews_navigation(array $block, array $header): array
{
    return $block['navigation'] ?? [
        'items'=>$header['links'], 'enabled'=>$header['show_links'], 'show_title'=>true, 'mode'=>'grid',
        'columns'=>$block['params']['columns'], 'width'=>100, 'height'=>256, 'padding'=>0, 'align'=>'start',
        'container'=>'transparent', 'item_style'=>'inherit', 'button_label'=>'', 'button_icon'=>'', 'direction'=>'auto',
    ];
}

function af_fastnews_navigation_validate(array $input): array
{
    $invalid = static fn() => new InvalidArgumentException(af_fastnews_lang('nav_invalid'));
    $out = [];
    foreach (af_fastnews_navigation_choices() as $key => $choices) {
        $value = $input[$key] ?? null;
        if (!is_string($value) || !isset($choices[$value])) throw $invalid();
        $out[$key] = $value;
    }
    foreach (['columns'=>[1,4], 'width'=>[25,100], 'height'=>[80,640], 'padding'=>[0,48]] as $key => [$min, $max]) {
        $value = $input[$key] ?? null;
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^\d{1,3}$/D', (string)$value)
            || (int)$value < $min || (int)$value > $max) throw $invalid();
        $out[$key] = (int)$value;
    }
    foreach (['enabled','show_title'] as $key) $out[$key] = af_fastnews_panel_value($input[$key] ?? false, 'flag', 0);
    foreach (['button_label'=>['textline',120], 'button_icon'=>['icon',100]] as $key => [$kind,$limit]) {
        $value = $input[$key] ?? '';
        $out[$key] = af_fastnews_panel_value($value, $kind, $limit);
        if ((!is_string($value) || trim($value) !== '') && $out[$key] === '') throw $invalid();
    }
    $items = $input['items'] ?? [];
    if (!is_array($items) || count($items) > 25) throw $invalid();
    foreach ($items as &$row) {
        if (!is_array($row)) throw $invalid();
        if (($row['style'] ?? '') === 'inherit') unset($row['style']);
    }
    unset($row);
    [$validated, $errors] = af_forum_header_validate(['links'=>$items]);
    if ($errors) throw new InvalidArgumentException(implode(' ', $errors));
    return $out + ['items'=>$validated['links']];
}

/** One schema drives ACP fields, validation and existing settings reads. */
function af_fastnews_panel_fields(string $type): array
{
    return match ($type) {
        'text' => ['text'=>[af_fastnews_lang('text'), 'text', 3000], 'welcome'=>[af_fastnews_lang('hdr_use_welcome'), 'flag', 0]],
        'news' => ['mode'=>[af_fastnews_lang('hdr_news_mode'), 'news_mode', 0]],
        'post' => ['source'=>[af_fastnews_lang('hdr_post_source'), 'textline', 1024], 'length'=>[af_fastnews_lang('hdr_excerpt_length'), 'number', 280],
            'comment'=>[af_fastnews_lang('hdr_comment'), 'text', 600], 'award'=>[af_fastnews_lang('hdr_award_period'), 'textline', 120]],
        'links' => ['columns'=>[af_fastnews_lang('hdr_columns'), 'number', 2]],
        'staff' => ['people'=>[af_fastnews_lang('hdr_staff_people'), 'text', 1800]],
        'promo' => ['image'=>[af_fastnews_lang('image'), 'image', 1024], 'url'=>[af_fastnews_lang('hdr_url'), 'url', 1024], 'text'=>[af_fastnews_lang('text'), 'text', 800],
            'fit'=>[af_fastnews_lang('hdr_contain_image'), 'flag', 0]],
        'status' => ['icon'=>['Font Awesome', 'icon', 100], 'text'=>[af_fastnews_lang('hdr_status'), 'text', 800], 'date'=>[af_fastnews_lang('hdr_date'), 'date', 10], 'url'=>[af_fastnews_lang('hdr_url'), 'url', 1024]],
        'announcement' => ['text'=>[af_fastnews_lang('text'), 'text', 2400], 'date'=>[af_fastnews_lang('hdr_date'), 'date', 10], 'image'=>[af_fastnews_lang('image'), 'image', 1024],
            'url'=>[af_fastnews_lang('hdr_url'), 'url', 1024], 'pinned'=>[af_fastnews_lang('hdr_pin'), 'flag', 0]],
        default => [],
    };
}

function af_fastnews_panel_value(mixed $value, string $kind, int $limit): mixed
{
    if ($kind === 'news_mode') {
        if ($value === null || $value === '') return 'compact';
        return in_array($value, ['single', 'list', 'compact'], true) ? $value : '';
    }
    if ($kind === 'flag') return in_array($value, [true, 1, '1'], true);
    if ($kind === 'number') {
        $value = is_scalar($value) && ctype_digit((string)$value) ? (int)$value : $limit;
        return $limit === 2 ? max(1, min(4, $value)) : max(80, min(600, $value));
    }
    if (!is_string($value)) return '';
    $value = trim($value);
    if (strlen($value) > $limit) return '';
    return match ($kind) {
        'url', 'image' => af_forum_header_url($value) ?? '',
        'icon' => preg_match('/^(?:(?:fa-solid|fa-regular|fa-brands|fas|far|fab) )?fa-[a-z0-9-]{1,48}$/D', $value) ? $value : '',
        'date' => preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)
            && checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) ? $value : '',
        default => $value,
    };
}

function af_fastnews_panel_record(array $input, string $type): array
{
    $params = [];
    foreach (af_fastnews_panel_fields($type) as $key => [, $kind, $limit]) {
        $params[$key] = af_fastnews_panel_value($input['params'][$key] ?? null, $kind, $limit);
    }
    $groups = is_string($input['groups'] ?? null) ? $input['groups'] : '';
    $groups = array_values(array_unique(array_filter(array_map('intval', preg_split('/[,\s]+/', substr($groups, 0, 150)) ?: []),
        static fn(int $id): bool => $id > 0)));
    $width = is_scalar($input['width'] ?? null) ? (int)$input['width'] : 12;
    $record = [
        'type'=>$type, 'title'=>af_fastnews_panel_value($input['title'] ?? '', 'textline', 180),
        'active'=>af_fastnews_panel_value($input['active'] ?? true, 'flag', 0),
        'width'=>isset(af_fastnews_panel_widths()[$width]) ? $width : 12,
        'position'=>($input['position'] ?? '') === 'row' ? 'row' : 'flow',
        'audience'=>in_array($input['audience'] ?? '', ['guest','member'], true) ? $input['audience'] : 'all',
        'groups'=>implode(',', $groups), 'params'=>$params,
    ];
    if ($type === 'links' && array_key_exists('navigation', $input)) {
        if (!is_array($input['navigation'])) throw new InvalidArgumentException(af_fastnews_lang('nav_invalid'));
        $record['navigation'] = af_fastnews_navigation_validate($input['navigation']);
    }
    if ($type === 'post') {
        if (isset($input['featured']) && !is_array($input['featured'])) throw new InvalidArgumentException(af_fastnews_lang('featured_invalid'));
        $record['featured'] = af_fastnews_featured_settings($input['featured'] ?? []);
    }
    if ($type === 'leaderboard') {
        if (isset($input['leaderboard']) && !is_array($input['leaderboard'])) {
            throw new InvalidArgumentException(af_fastnews_lang('leaderboard_invalid'));
        }
        $record['leaderboard'] = af_fastnews_leaderboard_settings($input['leaderboard'] ?? []);
    }
    return $record;
}

/** A missing configuration preserves WARP-02.1 until the constructor is saved. */
function af_fastnews_panel_config(mixed $stored): ?array
{
    if (!is_array($stored) || !in_array($stored['version'] ?? null, [1, 2], true)) return null;
    $result = ['version'=>2, 'blocks'=>[], 'news'=>[]];
    foreach (['blocks'=>24,'news'=>24] as $collection => $limit) {
        $records = $stored[$collection] ?? [];
        if (!is_array($records)) return null;
        foreach (array_slice($records, 0, $limit, true) as $id => $input) {
            if (!is_string($id) || !preg_match('/^b[0-9a-f]{12}$/D', $id) || !is_array($input)) continue;
            $type = $collection === 'news' ? 'announcement' : ($input['type'] ?? '');
            if ($type !== 'announcement' && (!is_string($type) || !isset(af_fastnews_panel_types()[$type]))) continue;
            if ($collection === 'blocks' && $type === 'announcement') continue;
            $result[$collection][$id] = af_fastnews_panel_record($input, $type);
        }
    }
    if ($stored['version'] === 2 && array_key_exists('composition', $stored)) {
        $composition = af_fastnews_normalize_composition($stored['composition'], $result['blocks']);
        if ($composition === null) return null;
        if ($composition !== []) $result['composition'] = $composition;
    }
    return $result;
}

function af_fastnews_panel_group_matches(string $groups, bool $guestPreview = false): bool
{
    return $groups === '' || is_member($groups, $guestPreview ? ['usergroup'=>1, 'additionalgroups'=>''] : false);
}

function af_fastnews_panel_visible(array $entry, bool $guestPreview = false): bool
{
    global $mybb;
    $member = !$guestPreview && !empty($mybb->user['uid']);
    if (!$entry['active'] || ($entry['audience'] === 'member' && !$member) || ($entry['audience'] === 'guest' && $member)) return false;
    return af_fastnews_panel_group_matches($entry['groups'], $guestPreview);
}
