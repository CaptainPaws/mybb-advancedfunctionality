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
        'af_atf_style_default_accent' => ['Пресет по умолчанию', 'Идентификатор пресета из разрешённых.', 'text', 'astral'],
        'af_atf_style_presets' => ['Разрешённые пресеты', 'Идентификаторы пресетов через запятую.', 'text', implode(',', array_keys(af_atf_style_presets()))],
        'af_atf_style_backgrounds' => ['Выбор фона', 'Разрешить пользователям выбирать фон.', 'yesno', '1'],
        'af_atf_style_default_background' => ['Фон по умолчанию', 'Идентификатор из коллекции или default для штатного фона.', 'text', 'default'],
        'af_atf_style_collection' => ['Коллекция фонов', 'По одному фону на строку: идентификатор|название|images/файл.webp. Допустимы локальные растровые файлы в images/ и uploads/.', 'textarea', ''],
        'af_atf_style_no_background' => ['Отключение фона', 'Разрешить вариант «Без изображения».', 'yesno', '1'],
    ];
}

/** The same parser serves ACP validation and runtime fallback for removed files. */
function af_atf_style_backgrounds(string $source): array
{
    $items = $errors = [];
    $root = realpath(MYBB_ROOT) ?: rtrim(MYBB_ROOT, '/\\');
    $lines = preg_split('/\R/', trim($source));
    foreach ($lines as $index => $line) {
        if (trim($line) === '') continue;
        [$id, $title, $path] = array_pad(array_map('trim', explode('|', $line, 3)), 3, '');
        if (!preg_match('/^[a-z][a-z0-9-]{0,23}$/D', $id) || in_array($id, ['default', 'none'], true)
            || isset($items[$id]) || count($items) >= 24
            || $title === '' || strlen($title) > 180
            || !preg_match('~^(images|uploads)/(?:[a-z0-9_-]+/)*[a-z0-9_.-]+\.(?:avif|gif|jpe?g|png|webp)$~iD', $path, $directory)) {
            $errors[] = $index + 1;
            continue;
        }
        $file = realpath($root.'/'.$path);
        $base = realpath($root.'/'.$directory[1]);
        if ($file === false || $base !== $root.DIRECTORY_SEPARATOR.$directory[1]
            || !str_starts_with($file, $base.DIRECTORY_SEPARATOR) || !is_file($file)) {
            $errors[] = $index + 1;
            continue;
        }
        $items[$id] = ['label' => $title, 'image' => $path];
    }
    return [$items, $errors];
}

function af_atf_style_policy(): array
{
    static $policy;
    if (isset($policy)) return $policy;
    global $mybb;
    $settings = (array)$mybb->settings;
    foreach (af_atf_style_setting_definitions() as $key => $definition) {
        $settings[$key] ??= $definition[3];
    }
    $english = (($mybb->user['language'] ?? '') ?: ($settings['bblanguage'] ?? 'russian')) !== 'russian';
    $enabled = array_flip(array_map('trim', explode(',', $settings['af_atf_style_presets'])));
    $presets = [];
    foreach (af_atf_style_presets() as $id => [$ru, $en, $main, $light, $dark]) {
        $presets[$id] = [
            'label' => $english ? $en : $ru,
            'main' => $main, 'light' => $light, 'dark' => $dark,
            'glow' => 'color-mix(in srgb, '.$main.' 78%, transparent)',
            'gradient' => "linear-gradient(145deg, $light, $main 48%, $dark)",
            'enabled' => isset($enabled[$id]),
        ];
    }
    $available = array_filter($presets, static fn(array $preset): bool => $preset['enabled']);
    $defaultAccent = $settings['af_atf_style_default_accent'];
    if (!isset($available[$defaultAccent])) $defaultAccent = array_key_first($available) ?? 'astral';
    [$images] = af_atf_style_backgrounds($settings['af_atf_style_collection']);
    $none = $settings['af_atf_style_no_background'] === '1';
    $defaultBackground = $settings['af_atf_style_default_background'];
    if (!isset($images[$defaultBackground]) && !($none && $defaultBackground === 'none')) $defaultBackground = 'default';
    $editor = $settings['af_atf_style_editor'] === '1';
    return $policy = [
        'english' => $english,
        'presets' => $presets,
        'images' => $images,
        'defaults' => ['accent' => $defaultAccent, 'background' => $defaultBackground],
        'accents' => $editor && $settings['af_atf_style_accents'] === '1' ? $available : [],
        'backgrounds' => $editor && $settings['af_atf_style_backgrounds'] === '1'
            ? ['default' => ['label' => $english ? 'Default' : 'По умолчанию', 'image' => $images[$defaultBackground]['image'] ?? '']]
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
    return '--atf-theme-accent:'.$preset['main'].';--atf-theme-accent-light:'.$preset['light']
        .';--atf-theme-accent-dark:'.$preset['dark'].';--atf-theme-accent-glow:'.$preset['glow'].';';
}

/** Public read-only model consumed by AdvancedMenu. An empty model hides the editor. */
function af_atf_style_editor_model(): array
{
    global $mybb;
    if (!af_adaptivethemeframework_presentation_is_active()) return [];
    $policy = af_atf_style_policy();
    if (!$policy['accents'] && count($policy['backgrounds']) <= 1) return [];
    $backgrounds = $policy['backgrounds'];
    foreach ($backgrounds as &$entry) {
        if ($entry['image'] !== '') $entry['image'] = af_atf_style_url($entry['image']);
    }
    unset($entry);
    return [
        'english' => $policy['english'],
        'accents' => $policy['accents'],
        'backgrounds' => count($backgrounds) > 1 ? $backgrounds : [],
        'state' => af_adaptivethemeframework_presentation_preferences()['forum_style'],
        'defaults' => $policy['defaults'],
        'preview' => af_adaptivethemeframework_frame('card').af_adaptivethemeframework_frame('gem'),
        'action' => af_atf_style_url('misc.php?action=atf_presentation_preference'),
        'post_key' => (string)$mybb->post_code,
    ];
}

/** Serialize safe rules before first paint. The browser toggles IDs only. */
function af_atf_inject_forum_style(string &$page): void
{
    if (!preg_match('~<html(?=[\s>])~i', $page) || stripos($page, '</head>') === false || str_contains($page, 'data-atf-forum-style>')) return;
    $policy = af_atf_style_policy();
    $state = af_adaptivethemeframework_presentation_preferences()['forum_style'];
    $accent = $state['accent'] ?: $policy['defaults']['accent'];
    $background = $state['background'] ?: $policy['defaults']['background'];
    $page = (string)preg_replace('~<html(?=[\s>])~i', '<html data-atf-style-accent="'.$accent
        .'" data-atf-style-background="'.$background.'"', $page, 1);

    $css = '';
    foreach ($policy['accents'] + [$accent => $policy['presets'][$accent], $policy['defaults']['accent'] => $policy['presets'][$policy['defaults']['accent']]] as $id => $preset) {
        $css .= 'html[data-atf-style-accent="'.$id.'"]{'.af_atf_style_tokens($preset).'}';
    }
    $images = $policy['images'];
    foreach ($images as $id => $entry) {
        if ($id !== $policy['defaults']['background'] && !isset($policy['backgrounds'][$id])) continue;
        // JSON quoting also escapes angle brackets before the value enters <style>.
        $url = json_encode(af_atf_style_url($entry['image']), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_QUOT);
        $css .= 'html[data-atf-style-background="'.$id.'"]'
            .'{--atf-style-background-image:linear-gradient(#060c1580,#060c15dd),url('.$url.');}';
    }
    $css .= 'html[data-atf-style-background]:not([data-atf-style-background="default"])'
        .' body.atf-active:not([data-af-layout="content-only"]){'
        .'background-image:var(--atf-style-background-image,none);background-size:cover;'
        .'background-position:center;background-repeat:no-repeat;background-attachment:fixed;}';
    $page = (string)preg_replace_callback('~</head>~i', static fn() => '<style data-atf-forum-style>'.$css.'</style></head>', $page, 1);
}
