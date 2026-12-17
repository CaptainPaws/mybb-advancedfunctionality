<?php
/** Shared data contract for header content providers and renderers. */
if (!defined('IN_MYBB')) die('No direct access');

const AF_FORUM_HEADER_LOADER_REVISION = 'AFN-06-R5.1';

function af_forum_header_dependency_path(string $component): string
{
    return __DIR__.'/addons/'.$component;
}

/** Load a mandatory header component by its fixed, add-on-relative path. */
function af_forum_header_require(string $component): void
{
    $file = af_forum_header_dependency_path($component);
    $relative = 'inc/plugins/advancedfunctionality/addons/'.$component;
    if (!is_file($file)) {
        throw new RuntimeException('Header dependency missing or inaccessible: '.$relative);
    }
    if (!is_readable($file)) {
        throw new RuntimeException('Header dependency not readable: '.$relative);
    }
    require_once $file;
}

function af_fastnews_lang(string $key, int|string ...$args): string
{
    global $lang;
    $name = 'af_fastnews_'.$key;
    $text = (string)($lang->$name ?? $name);
    return $args ? $lang->sprintf($text, ...$args) : $text;
}

function af_forum_header_defaults(): array
{
    return [
        'title' => 'WARP', 'subtitle' => 'Ролевой форум', 'description' => 'Гримдарк · Космос · Технологии',
        'show_title' => true, 'show_subtitle' => true, 'show_description' => true, 'show_logo' => false,
        'show_welcome' => true, 'show_welcome_title' => true,
        'welcome_title' => 'Добро пожаловать', 'welcome_text' => 'Создавайте персонажей и пишите свою историю среди звёзд.',
        'show_links' => true, 'links' => [],
        'show_banner' => true, 'banner_url' => '', 'banner_position' => 'default',
        'banner_fit' => 'cover', 'banner_shade' => '100', 'banner_effects' => [],
    ];
}

function af_forum_header_positions(): array
{
    return [
        'default' => [af_fastnews_lang('hdr_adaptive_default'), ''],
        'center' => [af_fastnews_lang('center'), 'center'],
        'top' => [af_fastnews_lang('hdr_top'), 'center top'],
        'bottom' => [af_fastnews_lang('hdr_bottom'), 'center bottom'],
        'left' => [af_fastnews_lang('left'), 'left center'],
        'right' => [af_fastnews_lang('right'), 'right center'],
    ];
}

function af_forum_header_fits(): array
{
    return ['cover' => af_fastnews_lang('hdr_fit_cover'), 'contain' => af_fastnews_lang('hdr_fit_contain'), 'fill' => af_fastnews_lang('hdr_fill')];
}

function af_forum_header_audiences(): array
{
    return ['all' => af_fastnews_lang('hdr_audience_all'), 'guest' => af_fastnews_lang('hdr_guests'), 'member' => af_fastnews_lang('hdr_member')];
}

function af_forum_header_link_styles(): array
{
    return ['text'=>af_fastnews_lang('text'), 'button'=>af_fastnews_lang('hdr_link_button'), 'badge'=>af_fastnews_lang('hdr_badge'), 'line'=>af_fastnews_lang('hdr_accent_line'), 'icon'=>af_fastnews_lang('hdr_with_icon')];
}

function af_forum_header_link_effects(): array
{
    return ['inherit'=>af_fastnews_lang('hdr_inherit_link_effect'), 'none'=>af_fastnews_lang('hdr_no_effect'), 'color'=>af_fastnews_lang('hdr_color'), 'glow'=>af_fastnews_lang('glow'),
        'line'=>af_fastnews_lang('hdr_accent_line'), 'lift'=>af_fastnews_lang('hdr_lift'), 'surface'=>af_fastnews_lang('surface')];
}

/** Validate URLs before normalizing them against the forum base URL. */
function af_forum_header_url(string $value): ?string
{
    if ($value === '') return '';
    if (strlen($value) > 1024 || preg_match('~[\x00-\x20\x7f\\\\<>"\x27]~', $value)
        || str_starts_with($value, '//')) return null;
    if (preg_match('~^[^/?#]*:~', $value)) {
        $parts = parse_url($value);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || filter_var($value, FILTER_VALIDATE_URL) === false) return null;
    }
    return $value;
}

/** Validate both ACP input and stored settings that were edited outside this form. */
function af_forum_header_validate(array $input): array
{
    $data = af_forum_header_defaults();
    $errors = [];
    $lengths = ['title'=>240, 'subtitle'=>240, 'description'=>600, 'welcome_title'=>240, 'welcome_text'=>2400];
    foreach ($lengths as $key => $max) {
        if (!array_key_exists($key, $input)) continue;
        if (!is_string($input[$key]) || strlen(trim($input[$key])) > $max) {
            $errors[] = af_fastnews_lang('hdr_text_too_long');
            continue;
        }
        $data[$key] = trim($input[$key]);
    }
    foreach ($data as $key => $default) {
        if (is_bool($default) && array_key_exists($key, $input)) {
            $data[$key] = in_array($input[$key], [true, '1', 1], true);
        }
    }
    foreach (['banner_position' => af_forum_header_positions(), 'banner_fit' => af_forum_header_fits()] as $key => $options) {
        $value = $input[$key] ?? $data[$key];
        if (is_string($value) && isset($options[$value])) {
            $data[$key] = $value;
        } else {
            $errors[] = af_fastnews_lang('hdr_invalid_fit');
        }
    }
    $shade = $input['banner_shade'] ?? $data['banner_shade'];
    if (is_string($shade) && preg_match('/^(?:100|[0-9]{1,2})$/D', $shade)) {
        $data['banner_shade'] = (string)(int)$shade;
    } else {
        $errors[] = af_fastnews_lang('hdr_shade_invalid');
    }
    $banner = $input['banner_url'] ?? '';
    $url = is_string($banner) ? af_forum_header_url(trim($banner)) : null;
    if ($url === null || ($url !== '' && str_starts_with($url, '#'))) {
        $errors[] = af_fastnews_lang('hdr_banner_url_invalid');
    } else {
        $data['banner_url'] = $url;
    }

    if (array_key_exists('banner_effects', $input)) {
        if (is_array($input['banner_effects'])) $data['banner_effects'] = $input['banner_effects'];
        else $errors[] = af_fastnews_lang('hdr_effects_structure');
    }

    foreach (['banner_height'=>[120, 960], 'banner_fade'=>[0, 100]] as $key => [$min, $max]) {
        $value = $input[$key] ?? '';
        if ($value === '') continue;
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^\d{1,3}$/D', (string)$value)
            || (int)$value < $min || (int)$value > $max) {
            $errors[] = af_fastnews_lang($key === 'banner_height' ? 'hdr_banner_height_invalid' : 'hdr_banner_fade_invalid');
            continue;
        }
        $data[$key] = (int)$value;
    }

    if (array_key_exists('banner_focus', $input)) {
        $focus = $input['banner_focus'];
        if (!is_array($focus) || array_diff_key($focus, ['desktop'=>true, 'tablet'=>true, 'mobile'=>true])) {
            $errors[] = af_fastnews_lang('hdr_focus_check');
        } else {
            foreach ($focus as $device => $point) {
                if (!is_array($point) || array_diff_key($point, ['x'=>true, 'y'=>true])) {
                    $errors[] = af_fastnews_lang('hdr_focus_check');
                    continue;
                }
                $x = $point['x'] ?? '';
                $y = $point['y'] ?? '';
                if ($x === '' && $y === '') continue;
                foreach ([$x, $y] as $coordinate) {
                    if ((!is_int($coordinate) && !is_string($coordinate))
                        || !preg_match('/^(?:100|[0-9]{1,2})$/D', (string)$coordinate)) {
                        $errors[] = af_fastnews_lang('hdr_focus_range');
                        continue 2;
                    }
                }
                $data['banner_focus'][$device] = ['x'=>(int)$x, 'y'=>(int)$y];
            }
        }
    }

    $rows = $input['links'] ?? [];
    if (!is_array($rows)) {
        $errors[] = af_fastnews_lang('hdr_links_invalid');
        $rows = [];
    }
    $number = 0;
    foreach ($rows as $row) {
        ++$number;
        if (!is_array($row) || !empty($row['delete'])) continue;
        $label = is_string($row['label'] ?? null) ? trim($row['label']) : '';
        $rawUrl = is_string($row['url'] ?? null) ? trim($row['url']) : '';
        $icon = is_string($row['icon'] ?? null) ? trim($row['icon']) : '';
        if ($label === '' && $rawUrl === '' && $icon === '') continue;
        $url = af_forum_header_url($rawUrl);
        $order = $row['order'] ?? '0';
        $audience = $row['audience'] ?? 'all';
        if ($label === '' || strlen($label) > 240 || $url === null || $url === ''
            || ($icon !== '' && !preg_match('/^(?:(?:fa-solid|fa-regular|fa-brands|fas|far|fab) )?fa-[a-z0-9-]{1,48}$/D', $icon))
            || (!is_int($order) && !is_string($order)) || !preg_match('/^\d{1,4}$/D', (string)$order)
            || !is_string($audience) || !isset(af_forum_header_audiences()[$audience])) {
            $errors[] = af_fastnews_lang('hdr_check_link', $number);
            continue;
        }
        if (count($data['links']) >= 24) {
            $errors[] = af_fastnews_lang('hdr_link_limit');
            break;
        }
        $appearance = [];
        foreach (['style'=>af_forum_header_link_styles(), 'effect'=>af_forum_header_link_effects()] as $key => $choices) {
            if (!array_key_exists($key, $row)) continue;
            $value = $row[$key];
            if (!is_string($value) || !isset($choices[$value])) {
                $errors[] = af_fastnews_lang('hdr_check_link_style', $number);
                continue;
            }
            $appearance[$key] = $value;
        }
        $data['links'][] = [
            'label' => $label, 'url' => $url, 'icon' => $icon, 'order' => (int)$order, 'audience' => $audience,
            'description' => is_string($row['description'] ?? null) && strlen(trim($row['description'])) <= 360 ? trim($row['description']) : '',
            'active' => in_array($row['active'] ?? false, [true, '1', 1], true),
            'new_tab' => in_array($row['new_tab'] ?? false, [true, '1', 1], true),
        ] + $appearance;
    }
    usort($data['links'], static fn(array $a, array $b): int => $a['order'] <=> $b['order']);
    return [$data, array_values(array_unique($errors))];
}
