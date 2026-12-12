<?php
/** Typed overrides for the existing ATF preset registry. */
if (!defined('IN_MYBB')) die('No direct access');

function af_atf_preset_zones(): array
{
    return [
        'Металл' => [
            'metal' => ['Основной металл', '--atf-frame-metal', '#6B747F'],
            'metal_light' => ['Светлые фаски', '--atf-frame-metal-light', '#C2C8CE'],
            'metal_dark' => ['Тёмные поверхности', '--atf-frame-metal-dark', '#303841'],
            'metal_shadow' => ['Тени', '--atf-frame-metal-shadow', '#121922'],
        ],
        'Кристаллы' => [
            'crystal' => ['Основной цвет', '--atf-theme-accent', null],
            'light' => ['Светлые грани', '--atf-theme-accent-light', null],
            'dark' => ['Тёмные грани', '--atf-theme-accent-dark', null],
            'glint' => ['Блики', '--atf-frame-crystal-glint', '#F8F7FF'],
        ],
        'Технологические элементы' => [
            'insert' => ['Световые вставки', '--atf-frame-insert', null],
            'detail' => ['Декоративные акценты', '--atf-frame-detail', null],
            'glow_color' => ['Свечение', '--atf-theme-accent-glow', null],
        ],
        'Сепараторы' => [
            'separator' => ['Линия', '--atf-separator-color', null],
            'separator_glow' => ['Свечение линии', '--atf-separator-glow', null],
        ],
        'Карточки форумов' => [
            'tint_color' => ['Акцентный фильтр', '--atf-card-tint-color', null],
            'halo_color' => ['Локальная подсветка', '--atf-card-glow-color', null],
        ],
        'Интерфейс' => [
            'link' => ['Акцентные ссылки', '--atf-interface-link', '#39D5DF'],
            'nav' => ['Активная навигация', '--atf-interface-nav', null],
            'icon' => ['Декоративные иконки', '--atf-interface-icon', '#DFE2EA'],
        ],
    ];
}

function af_atf_preset_levels(): array
{
    return [
        'glow' => ['Свечение рамок', '--atf-theme-glow-strength', 100],
        'tint' => ['Акцентный фильтр карточек', '--atf-card-tint-strength', 15],
        'halo' => ['Локальная подсветка карточек', '--atf-card-glow-strength', 16],
        'shade' => ['Затемнение карточек', '--atf-card-shade-strength', 89],
    ];
}

function af_atf_preset_hex(mixed $value): bool
{
    return is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value) === 1;
}

/** Invalid persisted overrides fall back to the seed. ACP saves reject them. */
function af_atf_preset_validate(array $input, array $seed, bool $strict = false): ?array
{
    $record = $seed;
    $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
    if (strlen($name) > 140 || ($strict && $name === '')) return null;
    if ($name !== '') $record['name'] = $seed['builtin'] && $seed['name'] === '' && $name === $seed['ru'] ? '' : $name;

    $main = $input['main'] ?? $seed['main'];
    if (af_atf_preset_hex($main)) $record['main'] = strtoupper($main);
    elseif ($strict) return null;
    $mode = $input['mode'] ?? $seed['mode'];
    if (in_array($mode, ['simple', 'advanced'], true)) $record['mode'] = $mode;
    elseif ($strict) return null;
    $record['enabled'] = in_array($input['enabled'] ?? $seed['enabled'], [true, 1, '1'], true);
    $order = $input['order'] ?? $seed['order'];
    if ((is_string($order) || is_int($order)) && preg_match('/^\d{1,4}$/D', (string)$order)) $record['order'] = (int)$order;
    elseif ($strict) return null;

    foreach (af_atf_preset_zones() as $zone) {
        foreach ($zone as $key => $definition) {
            $value = $input['colors'][$key] ?? $seed['colors'][$key] ?? '';
            if ($value === '') unset($record['colors'][$key]);
            elseif (af_atf_preset_hex($value)) $record['colors'][$key] = strtoupper($value);
            elseif ($strict) return null;
        }
    }
    foreach (af_atf_preset_levels() as $key => [, , $default]) {
        $value = $input['levels'][$key] ?? $seed['levels'][$key] ?? $default;
        if ((is_string($value) || is_int($value)) && preg_match('/^(?:100|[0-9]{1,2})$/D', (string)$value)) {
            $record['levels'][$key] = (int)$value;
        } elseif ($strict) return null;
    }
    return $record;
}

function af_atf_preset_seeds(array $settings): array
{
    $builtins = af_atf_style_presets();
    $enabled = array_map('trim', explode(',', (string)($settings['af_atf_style_presets'] ?? implode(',', array_keys($builtins)))));
    $seeds = [];
    $order = 0;
    foreach ($builtins as $id => [$ru, $en, $main, $light, $dark]) {
        $seeds[$id] = [
            'name' => '', 'ru' => $ru, 'en' => $en, 'main' => $main,
            'seed_main' => $main, 'seed_light' => $light, 'seed_dark' => $dark,
            'enabled' => in_array($id, $enabled, true), 'order' => $order += 10,
            'builtin' => true, 'mode' => 'simple', 'colors' => [], 'levels' => [],
        ];
    }
    return $seeds;
}

function af_atf_preset_custom_seed(): array
{
    $seed = af_atf_preset_seeds([])['astral'];
    return array_replace($seed, ['builtin' => false, 'order' => 200, 'ru' => '', 'en' => '']);
}

function af_atf_preset_library(array $settings): array
{
    $records = af_atf_preset_seeds($settings);
    $stored = json_decode((string)($settings['af_atf_preset_library'] ?? ''), true);
    foreach ((array)($stored['records'] ?? []) as $id => $record) {
        if (!is_string($id) || !is_array($record) || (!isset($records[$id]) && !preg_match('/^custom-[a-f0-9]{12}$/D', $id))) continue;
        $seed = $records[$id] ?? af_atf_preset_custom_seed();
        if (!$seed['builtin']) {
            foreach (['seed_main','seed_light','seed_dark'] as $key) {
                if (af_atf_preset_hex($record[$key] ?? null)) $seed[$key] = strtoupper($record[$key]);
            }
        }
        $records[$id] = af_atf_preset_validate($record, $seed) ?? $seed;
    }
    uasort($records, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);
    $available = array_filter($records, static fn(array $preset): bool => $preset['enabled']);
    if (!$available) {
        $records['astral']['enabled'] = true;
        $available = ['astral' => $records['astral']];
    }
    $default = $stored['default'] ?? $settings['af_atf_style_default_accent'] ?? 'astral';
    if (!is_string($default) || !isset($available[$default])) $default = array_key_first($available);
    return ['records' => $records, 'default' => $default];
}

/** Stored records contain only editable values. Seed values remain versioned in PHP. */
function af_atf_preset_storage(array $library, array $settings): string
{
    $seeds = af_atf_preset_seeds($settings);
    $fields = array_flip(['name','main','mode','enabled','order','colors','levels']);
    $records = [];
    foreach ($library['records'] as $id => $record) {
        $editable = array_intersect_key($record, $fields);
        if (!$record['builtin']) {
            $editable += array_intersect_key($record, array_flip(['seed_main','seed_light','seed_dark']));
        }
        if (!isset($seeds[$id]) || $editable !== array_intersect_key($seeds[$id], $fields)) $records[$id] = $editable;
    }
    return json_encode(['default' => $library['default'], 'records' => $records], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

function af_atf_preset_recipes(array $record): array
{
    return [
        'light' => ['seed' => $record['seed_light'], 'derived' => 'color-mix(in srgb,var(--atf-theme-accent),white 55%)'],
        'dark' => ['seed' => $record['seed_dark'], 'derived' => 'color-mix(in srgb,var(--atf-theme-accent),#100a1c 67%)'],
        'glow_color' => ['seed' => null, 'derived' => 'color-mix(in srgb,var(--atf-theme-accent) 78%,transparent)'],
    ];
}

function af_atf_preset_theme(array $record, bool $english): array
{
    $advanced = $record['mode'] === 'advanced';
    $main = ($advanced ? ($record['colors']['crystal'] ?? null) : null) ?? $record['main'];
    $tokens = ['--atf-theme-accent' => $main];
    $preview = [];
    foreach (af_atf_preset_recipes($record) as $key => $recipe) {
        $token = '--atf-theme-accent-'.($key === 'glow_color' ? 'glow' : $key);
        $value = ($advanced ? ($record['colors'][$key] ?? null) : null)
            ?? ($main === $record['seed_main'] && $recipe['seed'] !== null ? $recipe['seed'] : $recipe['derived']);
        $tokens[$token] = $value;
        $preview[$key] = str_replace('var(--atf-theme-accent)', $main, $value);
    }
    if ($advanced) {
        foreach (af_atf_preset_zones() as $zone) {
            foreach ($zone as $key => [, $token]) {
                if (isset($record['colors'][$key])) $tokens[$token] = $record['colors'][$key];
            }
        }
    }
    foreach (af_atf_preset_levels() as $key => [, $token, $default]) {
        if (!$advanced && $key !== 'glow') continue;
        $value = $record['levels'][$key] ?? $default;
        $tokens[$token] = $key === 'glow' ? (string)($value / 100) : $value.'%';
    }
    return [
        'label' => $record['name'] ?: ($english ? $record['en'] : $record['ru']),
        'main' => $main, 'light' => $preview['light'], 'dark' => $preview['dark'],
        'gradient' => "linear-gradient(145deg, {$preview['light']}, $main 48%, {$preview['dark']})",
        'enabled' => $record['enabled'], 'tokens' => $tokens,
    ];
}
