<?php
/** Administrative content of the owned ATF index banner. */
if (!defined('IN_MYBB')) die('No direct access');

function af_atf_header_defaults(): array
{
    return [
        'title' => 'WARP', 'subtitle' => 'Ролевой форум', 'description' => 'Гримдарк · Космос · Технологии',
        'show_title' => true, 'show_subtitle' => true, 'show_description' => true, 'show_logo' => false,
        'show_welcome' => true, 'show_welcome_title' => true,
        'welcome_title' => 'Добро пожаловать', 'welcome_text' => 'Создавайте персонажей и пишите свою историю среди звёзд.',
        'show_links' => true, 'links' => [],
        'show_banner' => true, 'banner_url' => '', 'banner_position' => 'default',
        'banner_fit' => 'cover', 'banner_shade' => '100',
    ];
}

function af_atf_header_positions(): array
{
    return [
        'default' => ['По умолчанию (адаптивное)', ''],
        'center' => ['По центру', 'center'],
        'top' => ['Сверху', 'center top'],
        'bottom' => ['Снизу', 'center bottom'],
        'left' => ['Слева', 'left center'],
        'right' => ['Справа', 'right center'],
    ];
}

function af_atf_header_fits(): array
{
    return ['cover' => 'Заполнить с обрезкой', 'contain' => 'Вписать целиком', 'fill' => 'Растянуть'];
}

function af_atf_header_audiences(): array
{
    return ['all' => 'Все', 'guest' => 'Гости', 'member' => 'Авторизованные'];
}

/** Validate URLs before normalizing them against the forum base URL. */
function af_atf_header_url(string $value): ?string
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
function af_atf_header_validate(array $input): array
{
    $data = af_atf_header_defaults();
    $errors = [];
    $lengths = ['title'=>240, 'subtitle'=>240, 'description'=>600, 'welcome_title'=>240, 'welcome_text'=>2400];
    foreach ($lengths as $key => $max) {
        if (!array_key_exists($key, $input)) continue;
        if (!is_string($input[$key]) || strlen(trim($input[$key])) > $max) {
            $errors[] = 'Сократите текст в полях шапки.';
            continue;
        }
        $data[$key] = trim($input[$key]);
    }
    foreach ($data as $key => $default) {
        if (is_bool($default) && array_key_exists($key, $input)) {
            $data[$key] = in_array($input[$key], [true, '1', 1], true);
        }
    }
    foreach (['banner_position' => af_atf_header_positions(), 'banner_fit' => af_atf_header_fits()] as $key => $options) {
        $value = $input[$key] ?? $data[$key];
        if (is_string($value) && isset($options[$value])) {
            $data[$key] = $value;
        } else {
            $errors[] = 'Выберите допустимое положение и масштаб баннера.';
        }
    }
    $shade = $input['banner_shade'] ?? $data['banner_shade'];
    if (is_string($shade) && preg_match('/^(?:100|[0-9]{1,2})$/D', $shade)) {
        $data['banner_shade'] = (string)(int)$shade;
    } else {
        $errors[] = 'Интенсивность затемнения должна быть от 0 до 100.';
    }
    $banner = $input['banner_url'] ?? '';
    $url = is_string($banner) ? af_atf_header_url(trim($banner)) : null;
    if ($url === null || ($url !== '' && str_starts_with($url, '#'))) {
        $errors[] = 'Укажите допустимый URL изображения баннера.';
    } else {
        $data['banner_url'] = $url;
    }

    $rows = $input['links'] ?? [];
    if (!is_array($rows)) $rows = [];
    $number = 0;
    foreach ($rows as $row) {
        ++$number;
        if (!is_array($row) || !empty($row['delete'])) continue;
        $label = is_string($row['label'] ?? null) ? trim($row['label']) : '';
        $rawUrl = is_string($row['url'] ?? null) ? trim($row['url']) : '';
        $icon = is_string($row['icon'] ?? null) ? trim($row['icon']) : '';
        if ($label === '' && $rawUrl === '' && $icon === '') continue;
        $url = af_atf_header_url($rawUrl);
        $order = $row['order'] ?? '0';
        $audience = $row['audience'] ?? 'all';
        if ($label === '' || strlen($label) > 240 || $url === null || $url === ''
            || ($icon !== '' && !preg_match('/^(?:(?:fa-solid|fa-regular|fa-brands|fas|far|fab) )?fa-[a-z0-9-]{1,48}$/D', $icon))
            || (!is_int($order) && !is_string($order)) || !preg_match('/^\d{1,4}$/D', (string)$order)
            || !is_string($audience) || !isset(af_atf_header_audiences()[$audience])) {
            $errors[] = 'Проверьте название, URL, иконку, порядок и аудиторию ссылки №'.$number.'.';
            continue;
        }
        if (count($data['links']) >= 24) {
            $errors[] = 'В шапке можно разместить до 24 ссылок.';
            break;
        }
        $data['links'][] = [
            'label' => $label, 'url' => $url, 'icon' => $icon, 'order' => (int)$order, 'audience' => $audience,
            'active' => in_array($row['active'] ?? false, [true, '1', 1], true),
            'new_tab' => in_array($row['new_tab'] ?? false, [true, '1', 1], true),
        ];
    }
    usort($data['links'], static fn(array $a, array $b): int => $a['order'] <=> $b['order']);
    return [$data, array_values(array_unique($errors))];
}

function af_atf_header_settings(): array
{
    global $mybb;
    $stored = json_decode((string)($mybb->settings['af_atf_header_config'] ?? ''), true);
    return af_atf_header_validate(is_array($stored) ? $stored : [])[0];
}

/** Escape text and attributes, including ampersands in entity-like input. */
function af_atf_header_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Use the selected MyBB theme's logo. ACP previews use the board default. */
function af_atf_header_logo(bool $preview): string
{
    global $theme, $db;
    if ($preview) {
        $query = $db->simple_select('themes', 'properties', "def='1'", ['limit' => 1]);
        $properties = my_unserialize((string)$db->fetch_field($query, 'properties'));
        $logo = is_array($properties) ? ($properties['logo'] ?? '') : '';
    } else {
        $logo = $theme['logo'] ?? '';
    }
    return is_string($logo) ? (af_atf_header_url($logo) ?? '') : '';
}

function af_atf_header_absolute_url(string $url): string
{
    global $mybb;
    if (preg_match('~^(?:https?://|/|#)~i', $url)) return $url;
    return rtrim((string)$mybb->settings['bburl'], '/').'/'.$url;
}

function af_atf_header_art(array $data, bool $preview = false): string
{
    if (!$data['show_banner']) return '<div class="atf-index__hero-surface atf-index__hero-surface--empty" aria-hidden="true"></div>';
    $default = 'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/warp-city.svg';
    return '<div class="atf-index__hero-surface" aria-hidden="true"><img class="atf-index__banner-art" src="'
        .af_atf_header_escape(af_atf_header_absolute_url($data['banner_url'] ?: $default))
        .'" alt=""'.($preview ? '' : ' fetchpriority="high"').'></div>';
}

/** Shared frontend and ACP renderer. Only validated configuration reaches this boundary. */
function af_atf_render_header(array $data, string $audience, bool $preview = false): string
{
    $e = 'af_atf_header_escape';
    $title = $data['show_title'] ? $data['title'] : '';
    $branding = '';
    $logo = $data['show_logo'] ? af_atf_header_logo($preview) : '';
    if ($logo !== '') {
        $branding .= '<img class="atf-index__logo" src="'.$e(af_atf_header_absolute_url($logo))
            .'" alt="'.$e($title === '' ? (string)($GLOBALS['mybb']->settings['bbname'] ?? '') : '').'">';
    }
    if ($title !== '') $branding .= '<h1 id="atf-index-title">'.$e($title).'</h1>';
    if ($data['show_subtitle'] && $data['subtitle'] !== '') $branding .= '<p class="atf-index__subtitle">'.$e($data['subtitle']).'</p>';
    if ($data['show_description'] && $data['description'] !== '') $branding .= '<p class="atf-index__tagline">'.$e($data['description']).'</p>';

    $welcome = '';
    if ($data['show_welcome']) {
        if ($data['show_welcome_title'] && $data['welcome_title'] !== '') $welcome .= '<h2>'.$e($data['welcome_title']).'</h2>';
        if ($data['welcome_text'] !== '') $welcome .= '<p>'.$e($data['welcome_text']).'</p>';
    }

    $links = '';
    if ($data['show_links']) {
        foreach ($data['links'] as $link) {
            if (!$link['active'] || !in_array($link['audience'], ['all', $audience], true)) continue;
            $icon = $link['icon'];
            if ($icon !== '' && !str_contains($icon, ' ')) $icon = 'fa-solid '.$icon;
            $links .= '<li><a href="'.$e(af_atf_header_absolute_url($link['url'])).'"'
                .($link['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : '').'>'
                .($icon !== '' ? '<i class="'.$e($icon).'" aria-hidden="true"></i>' : '')
                .$e($link['label']).'</a></li>';
        }
    }
    if ($links !== '') $branding .= '<ul class="atf-index__hero-links" aria-label="Полезные ссылки">'.$links.'</ul>';

    $art = af_atf_header_art($data, $preview);
    if ($branding === '' && $welcome === '' && !$data['show_banner']) return '';

    $style = '';
    if ($data['show_banner']) {
        $position = af_atf_header_positions()[$data['banner_position']][1];
        if ($position !== '') $style .= '--atf-index-banner-position:'.$position.';';
        if ($data['banner_fit'] !== 'cover') $style .= '--atf-index-banner-fit:'.$data['banner_fit'].';';
        if ($data['banner_shade'] !== '100') $style .= '--atf-index-banner-shade-opacity:'.((int)$data['banner_shade'] / 100).';';
        // Preserve pre-existing stylesheet banner overrides in the default mode.
        if ($data['banner_url'] !== '') $style .= '--atf-index-banner-image:none;';
    }

    $class = 'atf-index__hero'.($branding === '' ? ' atf-index__hero--no-branding' : '');
    return '<section class="'.$class.'"'.($title !== '' ? ' aria-labelledby="atf-index-title"' : ' aria-label="Шапка форума"')
        .($style === '' ? '' : ' style="'.$e($style).'"').'>'.$art.af_adaptivethemeframework_frame('ornate')
        .($branding === '' ? '' : '<div class="atf-index__branding">'.$branding.'</div>')
        .($welcome === '' ? '' : '<div class="atf-index__welcome">'.$welcome.'</div>').'</section>';
}
