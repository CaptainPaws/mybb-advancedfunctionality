<?php
if (!defined('IN_MYBB')) die('No direct access');

/**
 * Owners supply authorized view data. Text/URLs are escaped here.
 * Slots ending in Html contain already escaped markup from trusted renderers.
 */
function af_character_catalog_h(string $value): string
{
    return htmlspecialchars_uni($value);
}

function af_character_catalog_text(string $key): string
{
    global $lang;
    static $fallback;
    $key = 'af_character_catalog_' . $key;
    if (isset($lang->{$key})) return (string)$lang->{$key};
    require_once __DIR__ . '/language.php';
    $fallback ??= af_character_catalog_language((string)($lang->language ?? 'english'));
    return $fallback[$key];
}

function af_character_catalog_component(string $owner, string $part): string
{
    return function_exists('af_atf_surface_attributes')
        ? af_atf_surface_attributes('atf.' . $owner . '.catalog.' . $part)
        : '';
}

function af_character_catalog_frame(string $role): string
{
    return function_exists('af_atf_component_frame') && function_exists('af_atf_active_visual_family')
        && af_is_addon_enabled('adaptivethemeframework')
        ? af_atf_component_frame($role, af_atf_active_visual_family())
        : '';
}

function af_character_catalog_control(array $field): string
{
    $name = af_character_catalog_h($field['name']);
    $label = af_character_catalog_h($field['label']);
    $value = (string)($field['value'] ?? '');
    $dependency = isset($field['dependsOn'])
        ? ' data-depends-on="' . af_character_catalog_h($field['dependsOn']) . '"' : '';
    $variant = !empty($field['variant']) ? ' data-af-character-variant-field' : '';
    $hidden = !empty($field['hidden']) ? ' hidden' : '';
    $disabled = $hidden !== '' ? ' disabled' : '';
    $html = '<label' . $variant . $hidden . '><span class="af-character-catalog__sr">' . $label . '</span>';
    if (!isset($field['options'])) {
        return $html . '<input type="text" name="' . $name . '" value="' . af_character_catalog_h($value)
            . '" placeholder="' . $label . '"></label>';
    }
    $html .= '<select name="' . $name . '"' . $dependency . $disabled . '>';
    foreach ($field['options'] as $key => $option) {
        $html .= '<option value="' . af_character_catalog_h((string)$key) . '"'
            . ((string)$key === $value ? ' selected' : '') . '>'
            . af_character_catalog_h((string)$option) . '</option>';
    }
    return $html . '</select></label>';
}

function af_character_catalog_render_card(string $owner, array $card): string
{
    $component = static fn(string $part): string => af_character_catalog_component($owner, $part);
    $url = af_character_catalog_h($card['url']);
    ob_start();
    require __DIR__ . '/card.php';
    return (string)ob_get_clean();
}

function af_character_catalog_render_results(string $owner, array $results): string
{
    $component = static fn(string $part): string => af_character_catalog_component($owner, $part);
    ob_start();
    require __DIR__ . '/results.php';
    return (string)ob_get_clean();
}

function af_character_catalog_render(string $owner, array $catalog): string
{
    $component = static fn(string $part): string => af_character_catalog_component($owner, $part);
    $filterId = 'af-character-catalog-filters-' . $owner;
    ob_start();
    require __DIR__ . '/view.php';
    return (string)ob_get_clean();
}

function af_character_catalog_count(int $count): string
{
    return af_character_catalog_h(af_character_catalog_text('found')) . ': ' . my_number_format($count);
}

function af_character_catalog_assets(): void
{
    af_add_css_once('inc/plugins/advancedfunctionality/assets/character-catalog.css', ['scope' => 'front']);
}
