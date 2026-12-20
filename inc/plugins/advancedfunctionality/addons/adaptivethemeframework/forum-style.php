<?php
/** Forum-wide style registry and public presentation contract. */
if (!defined('IN_MYBB')) die('No direct access');

function af_atf_style_presets(): array
{
    return [
        'astral'     => ['Астрал', 'Astral', '#9B65DC', '#E2B7FF', '#463076'],
        'fire'       => ['Огонь', 'Fire', '#EB6834', '#FFD18B', '#852E19'],
        'water'      => ['Вода', 'Water', '#287EC9', '#98DFFF', '#163B78'],
        'air'        => ['Воздух', 'Air', '#9DBCC8', '#F1FFFF', '#4D697E'],
        'earth'      => ['Земля', 'Earth', '#99734C', '#E1BD83', '#50392A'],
        'ice'        => ['Лёд', 'Ice', '#65BDE9', '#E2FAFF', '#346895'],
        'lightning'  => ['Молния', 'Lightning', '#8572EC', '#F0E4FF', '#5142A1'],
        'nature'     => ['Природа', 'Nature', '#499B66', '#C0ED8B', '#245335'],
        'light'      => ['Свет', 'Light', '#D9BA69', '#FFF7D0', '#88713C'],
        'darkness'   => ['Тьма', 'Darkness', '#6E708D', '#B4B5D0', '#29273C'],
        'death'      => ['Смерть', 'Death', '#748B69', '#D0DFBA', '#354739'],
        'life'       => ['Жизнь', 'Life', '#39BBA2', '#B3FFE2', '#226C62'],
        'blood'      => ['Кровь', 'Blood', '#BE2948', '#FF91A2', '#5E132B'],
        'chaos'      => ['Хаос', 'Chaos', '#D052AD', '#FFA8CF', '#5F397E'],
        'mind'       => ['Разум', 'Mind', '#4E99D7', '#B4BBFF', '#403B84'],
        'abyss'      => ['Бездна', 'Abyss', '#6941B5', '#B180FF', '#1C123B'],
        'gravity'    => ['Гравитация', 'Gravity', '#626BB8', '#C3BCF6', '#262C56'],
        'space'      => ['Пространство', 'Space', '#347EB5', '#9AE8FF', '#29275E'],
    ];
}

function af_atf_style_setting_definitions(): array
{
    return [
        'af_atf_style_editor' => ['Редактор стиля', 'Доступность редактора во вкладке «Тема».', 'yesno', '1'],
        'af_atf_style_accents' => ['Выбор акцента', 'Разрешить пользователям выбирать пресет.', 'yesno', '1'],
    ];
}

function af_atf_style_policy(?bool $english = null): array
{
    static $policies = [];
    global $mybb;
    $settings = (array)$mybb->settings;
    foreach (af_atf_style_setting_definitions() as $key => $definition) {
        $settings[$key] ??= $definition[3];
    }
    $english ??= (($mybb->user['language'] ?? '') ?: ($settings['bblanguage'] ?? 'russian')) !== 'russian';
    if (isset($policies[$english])) return $policies[$english];
    $library = af_atf_config_library('presets')['library'];
    $presets = array_map(static fn(array $record): array => af_atf_preset_theme($record, $english), $library['records']);
    $available = array_filter($presets, static fn(array $preset): bool => $preset['enabled']);
    $defaultAccent = $library['default'];
    $backgroundLibrary = af_atf_config_library('backgrounds')['library'];
    $images = [];
    foreach ($backgroundLibrary['records'] as $id => $record) {
        if (!$record['enabled'] || !af_atf_background_file($record['image'])) continue;
        if (!af_atf_background_file($record['thumbnail'])) $record['thumbnail'] = $record['image'];
        $images[$id] = $record;
    }
    $stock = $backgroundLibrary['stock'];
    if ($stock) {
        if (!af_atf_background_file($stock['image'])) $stock['image'] = '';
        if (!af_atf_background_file($stock['thumbnail'])) $stock['thumbnail'] = $stock['image'];
    }
    $none = $backgroundLibrary['allow_none'];
    $defaultBackground = $backgroundLibrary['default'];
    if (!isset($images[$defaultBackground]) && !($none && $defaultBackground === 'none')) $defaultBackground = 'default';
    $editor = $settings['af_atf_style_editor'] === '1';
    return $policies[$english] = [
        'english' => $english,
        'presets' => $presets,
        'images' => $images,
        'stock' => $stock,
        'defaults' => ['accent' => $defaultAccent, 'background' => $defaultBackground],
        'accents' => $editor && $settings['af_atf_style_accents'] === '1' ? $available : [],
        'backgrounds' => $editor && $backgroundLibrary['enabled']
            ? ['default' => ['label' => $english ? 'Default' : 'По умолчанию', 'image' => $images[$defaultBackground]['thumbnail'] ?? ($defaultBackground === 'default' ? ($stock['thumbnail'] ?? '') : '')]]
                + $images + ($none ? ['none' => ['label' => $english ? 'No image' : 'Без изображения', 'image' => '']] : [])
            : [],
    ];
}

/** Only these two IDs are stored. Empty choices inherit current ACP defaults. */
function af_atf_style_decode(string $value, bool $strict = false): ?array
{
    $input = json_decode($value, true);
    $policy = af_atf_style_policy();
    $state = ['accent' => '', 'background' => ''];
    if ($strict && (!is_array($input) || count($input) !== count($state))) return null;
    if (!is_array($input)) return $state;
    foreach (['accent' => 'accents', 'background' => 'backgrounds'] as $key => $group) {
        $id = $input[$key] ?? null;
        if (is_string($id) && ($id === '' || isset($policy[$group][$id]))) {
            $state[$key] = $id === 'default' ? '' : $id;
        } elseif ($strict) {
            return null;
        }
    }
    return $state;
}

function af_atf_style_url(string $path): string
{
    global $mybb;
    return rtrim((string)$mybb->settings['bburl'], '/').'/'.$path;
}

function af_atf_style_tokens(array $preset): string
{
    $css = '';
    foreach ($preset['tokens'] as $token => $value) $css .= $token.':'.$value.';';
    return $css;
}

/** Public read-only model consumed by AdvancedMenu. An empty model hides the editor. */
function af_atf_appearance_panel(): string
{
    if (!defined('ATF_STUDIO_FLAGS') || empty(ATF_STUDIO_FLAGS['runtime_v2_enabled'])
        || !af_adaptivethemeframework_presentation_is_active()) return '';
    require_once __DIR__.'/src/Runtime/Panel.php';
    return \ATF\Runtime\Panel::render();
}

function af_atf_style_editor_model(): array
{
    global $mybb;
    if (!af_adaptivethemeframework_presentation_is_active()) return [];
    $policy = af_atf_style_policy();
    if (!$policy['accents'] && count($policy['backgrounds']) <= 1) return [];
    $backgrounds = $policy['backgrounds'];
    foreach ($backgrounds as &$entry) {
        $image = $entry['thumbnail'] ?? $entry['image'];
        $entry = ['label'=>$entry['label'], 'image'=>$image === '' ? '' : af_atf_style_url($image)];
    }
    unset($entry);
    return [
        'english' => $policy['english'],
        'accents' => $policy['accents'],
        'backgrounds' => count($backgrounds) > 1 ? $backgrounds : [],
        'state' => af_adaptivethemeframework_presentation_preferences()['forum_style'],
        'defaults' => $policy['defaults'],
        'preview' => af_atf_background_layer().af_adaptivethemeframework_frame('card').af_adaptivethemeframework_frame('gem'),
        'action' => af_atf_style_url('misc.php?action=atf_presentation_preference'),
        'post_key' => (string)$mybb->post_code,
    ];
}

/** Serialize safe rules before first paint. The browser toggles IDs only. */
function af_atf_inject_forum_style(string &$page): void
{
    if (!preg_match('~<html(?=[\s>])~i', $page) || stripos($page, '</head>') === false || str_contains($page, 'data-atf-forum-style>')) return;
    if (af_atf_base_recovery()) return;
    $build = null;
    if (defined('ATF_STUDIO_FLAGS') && !empty(ATF_STUDIO_FLAGS['runtime_v2_enabled'])
        && !preg_match('~<body\b[^>]*\sdata-af-layout=(["\'])content-only\1~i', $page)) {
        require_once __DIR__.'/src/Runtime/Panel.php';
        $build = \ATF\Runtime\Panel::document();
    }
    if ($build) {
        $page = (string)preg_replace_callback('~<html(?=[\s>])~i', static fn() => '<html'.$build['attrs'], $page, 1);
        $page = (string)preg_replace_callback('~</head>~i', static fn() => $build['link'].'</head>', $page, 1);
    }
    $policy = af_atf_style_policy();
    $state = af_adaptivethemeframework_presentation_preferences()['forum_style'];
    $accent = $state['accent'] ?: $policy['defaults']['accent'];
    $background = $state['background'] ?: $policy['defaults']['background'];
    $stock = $policy['stock'];
    $stockAttribute = $stock ? ' data-atf-stock-background="'.($stock['image'] === '' ? 'theme' : 'image').'"' : '';
    $page = (string)preg_replace('~<html(?=[\s>])~i', '<html data-atf-style-accent="'.$accent
        .'" data-atf-style-background="'.$background.'"'.$stockAttribute, $page, 1);

    $css = '';
    foreach ($policy['accents'] + [$accent => $policy['presets'][$accent], $policy['defaults']['accent'] => $policy['presets'][$policy['defaults']['accent']]] as $id => $preset) {
        $css .= 'html[data-atf-style-accent="'.$id.'"]{'.af_atf_style_tokens($preset).'}';
    }
    $hasImages = (bool)$stock || $build !== null;
    if ($stock) {
        $css .= 'html[data-atf-style-background="default"]{'
            .af_atf_background_tokens($stock['effects'], $stock['image'] !== '' ? af_atf_style_url($stock['image']) : '').'}';
    }
    foreach ($policy['images'] as $id => $entry) {
        if ($id !== $policy['defaults']['background'] && !isset($policy['backgrounds'][$id])) continue;
        $hasImages = true;
        $css .= 'html[data-atf-style-background="'.$id.'"]{'
            .af_atf_background_tokens($entry['effects'], af_atf_style_url($entry['image'])).'}';
    }
    if ($hasImages) {
        $page = (string)preg_replace_callback('~<body\b[^>]*>~i',
            static fn(array $match): string => $match[0].af_atf_background_layer('atf-background-layer--page'), $page, 1);
    }
    $page = (string)preg_replace_callback('~</head>~i', static fn() => '<style data-atf-forum-style>'.$css.'</style></head>', $page, 1);
}
