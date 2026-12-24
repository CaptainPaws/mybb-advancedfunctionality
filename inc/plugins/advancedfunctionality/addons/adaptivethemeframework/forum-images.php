<?php
/** Per-forum card media carried by MyBB's existing forums cache. */
if (!defined('IN_MYBB')) die('No direct access');

function af_atf_forum_image_ranges(): array
{
    return [
        'x'=>['Горизонтальное положение',0,100,50],
        'y'=>['Вертикальное положение',0,100,50],
        'scale'=>['Масштаб',100,175,100],
        'brightness'=>['Яркость',40,150,100],
        'contrast'=>['Контрастность',50,150,100],
        'saturation'=>['Насыщенность',0,160,100],
        'shade'=>['Затемнение',0,100,89],
        'tint'=>['Акцентный фильтр',0,100,15],
        'glow'=>['Локальное свечение',0,100,16],
    ];
}

function af_atf_forum_image_inheritable(): array
{
    return ['shade','tint','glow'];
}

function af_atf_forum_image_effects(array $input, bool $strict = false): ?array
{
    $effects = [];
    foreach (af_atf_forum_image_ranges() as $key => [, $min, $max, $default]) {
        $raw = $input[$key] ?? (in_array($key, af_atf_forum_image_inheritable(), true) ? '' : $default);
        if ($raw === '' && in_array($key, af_atf_forum_image_inheritable(), true)) {
            $effects[$key] = '';
            continue;
        }
        $valid = (is_int($raw) || (is_string($raw) && ctype_digit($raw))) && (int)$raw >= $min && (int)$raw <= $max;
        if ($strict && !$valid) return null;
        $effects[$key] = $valid ? (int)$raw : $default;
    }
    return $effects;
}

function af_atf_forum_image_decode(string $raw): array
{
    $record = json_decode($raw, true);
    $path = static fn(mixed $value): string => is_string($value) && af_atf_background_path($value) ? $value : '';
    $original = $record['original'] ?? '';
    return [
        'image'=>$path($record['image'] ?? ''),
        'thumbnail'=>$path($record['thumbnail'] ?? ''),
        'original'=>is_string($original) && preg_match('~^uploads/(?:af_atf_forum_images|af_atf_backgrounds)/\.originals/[a-f0-9]{32}\.original$~D', $original) ? $original : '',
        'enabled'=>($record['enabled'] ?? true) === true,
        'cleared'=>($record['cleared'] ?? false) === true,
        'effects'=>af_atf_forum_image_effects((array)($record['effects'] ?? [])),
    ];
}

function af_atf_forum_image_schema(): bool
{
    global $db, $cache;
    if (!is_object($db) || $db->field_exists('af_atf_card_image', 'forums')) return true;
    $db->add_column('forums', 'af_atf_card_image', "varchar(2048) NOT NULL DEFAULT ''");
    if (!$db->field_exists('af_atf_card_image', 'forums')) return false;
    if (is_object($cache)) $cache->update_forums();
    return true;
}

function af_atf_forum_image_tokens(array $effects, string $image): string
{
    $css = $image === '' ? '' : '--atf-forum-image:'.af_atf_background_css_url($image).';';
    $css .= '--atf-forum-image-position:'.$effects['x'].'% '.$effects['y'].'%;'
        .'--atf-forum-image-scale:'.($effects['scale'] / 100).';'
        .'--atf-forum-image-filter:brightness('.$effects['brightness'].'%) contrast('.$effects['contrast'].'%) saturate('.$effects['saturation'].'%);';
    if ($effects['shade'] !== '') $css .= '--atf-card-shade-strength:'.$effects['shade'].'%;';
    if ($effects['tint'] !== '') $css .= '--atf-card-tint-strength:'.$effects['tint'].'%;';
    if ($effects['glow'] !== '') $css .= '--atf-card-glow-strength:'.$effects['glow'].'%;';
    return $css;
}

/** Attach art to cards MyBB has already authorized and rendered on the index. */
function af_atf_forum_images_apply(string $page): string
{
    global $cache;
    $forums = is_object($cache) ? $cache->read('forums') : [];
    if (!is_array($forums) || !$forums) return $page;
    return (string)preg_replace_callback(
        '~<article class="atf-card atf-forum-card" data-forum-id="([1-9][0-9]*)"[^>]*>~',
        static function (array $match) use ($forums): string {
            if (str_contains($match[0],' data-atf-forum-background=')) return $match[0];
            $raw = (string)($forums[(int)$match[1]]['af_atf_card_image'] ?? '');
            if ($raw === '') return $match[0];

            $record = af_atf_forum_image_decode($raw);
            if (!$record['enabled'] || $record['cleared'] || !af_atf_background_file($record['image'])) {
                if ($record['enabled'] && !$record['cleared'] && $record['image'] === '') return $match[0];
                return substr($match[0], 0, -1).' data-atf-forum-image-off>';
            }
            $tokens = af_atf_forum_image_tokens($record['effects'], af_atf_style_url($record['image']));
            return $match[0].'<div class="atf-forum-card__art" aria-hidden="true" style="'.af_atf_header_escape($tokens).'"></div>';
        },
        $page
    );
}

/** Use only existing MyBB records as migration sources. */
function af_atf_forum_legacy_record(int $fid): array
{
    global $cache;
    $forums = is_object($cache) ? $cache->read('forums') : [];
    $row = $forums[$fid] ?? [];
    return ($row['type'] ?? '') === 'f' && !empty($row['af_atf_card_image'])
        ? af_atf_forum_image_decode($row['af_atf_card_image']) : [];
}
