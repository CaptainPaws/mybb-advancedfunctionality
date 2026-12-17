<?php
if (!defined('IN_MYBB')) die('No direct access');

require_once dirname(__DIR__, 2).'/forum-header.php';
require_once __DIR__.'/header-composition.php';

function af_fastnews_panel_types(): array
{
    return [
        'banner'=>'Основной баннер', 'text'=>'Текст', 'news'=>'Новости и объявления',
        'post'=>'Лучший игровой пост', 'links'=>'Быстрые ссылки', 'staff'=>'Администрация',
        'promo'=>'Промобаннер', 'status'=>'Событие или статус',
    ];
}

function af_fastnews_panel_widths(): array
{
    return [12=>'Вся ширина', 6=>'Половина', 4=>'Треть', 8=>'Две трети', 3=>'Четверть'];
}

/** One schema drives ACP fields, validation and existing settings reads. */
function af_fastnews_panel_fields(string $type): array
{
    return match ($type) {
        'text' => ['text'=>['Текст', 'text', 3000], 'welcome'=>['Использовать прежнее приветствие', 'flag', 0]],
        'post' => ['source'=>['ID или ссылка на сообщение', 'textline', 1024], 'length'=>['Длина отрывка (80–600)', 'number', 280],
            'comment'=>['Комментарий', 'text', 600], 'award'=>['Период или награда', 'textline', 120]],
        'links' => ['columns'=>['Колонки (1–4)', 'number', 2]],
        'staff' => ['people'=>['ID пользователя | имя (необязательно) | роль', 'text', 1800]],
        'promo' => ['image'=>['Изображение', 'image', 1024], 'url'=>['Ссылка', 'url', 1024], 'text'=>['Текст', 'text', 800],
            'fit'=>['Вписать изображение целиком', 'flag', 0]],
        'status' => ['icon'=>['Font Awesome', 'icon', 100], 'text'=>['Статус', 'text', 800], 'date'=>['Дата', 'date', 10], 'url'=>['Ссылка', 'url', 1024]],
        'announcement' => ['text'=>['Текст', 'text', 2400], 'date'=>['Дата', 'date', 10], 'image'=>['Изображение', 'image', 1024],
            'url'=>['Ссылка', 'url', 1024], 'pinned'=>['Закрепить', 'flag', 0]],
        default => [],
    };
}

function af_fastnews_panel_value(mixed $value, string $kind, int $limit): mixed
{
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
    return [
        'type'=>$type, 'title'=>af_fastnews_panel_value($input['title'] ?? '', 'textline', 180),
        'active'=>af_fastnews_panel_value($input['active'] ?? true, 'flag', 0),
        'width'=>isset(af_fastnews_panel_widths()[$width]) ? $width : 12,
        'position'=>($input['position'] ?? '') === 'row' ? 'row' : 'flow',
        'audience'=>in_array($input['audience'] ?? '', ['guest','member'], true) ? $input['audience'] : 'all',
        'groups'=>implode(',', $groups), 'params'=>$params,
    ];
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
