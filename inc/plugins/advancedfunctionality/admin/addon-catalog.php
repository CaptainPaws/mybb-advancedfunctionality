<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    exit;
}

require_once __DIR__.'/ui.php';

function af_admin_addon_catalog(): void
{
    global $lang, $mybb;

    $url = 'index.php?module=advancedfunctionality';
    $e = [AF_Admin_UI::class, 'e'];
    $states = [
        'enabled' => $lang->af_on, 'disabled' => $lang->af_off,
        'uninstalled' => $lang->af_lc_uninstalled, 'unknown' => $lang->af_lc_unknown,
        'pending' => $lang->af_acp_pending,
    ];
    $query = trim($mybb->get_input('af_search'));
    $filter = $mybb->get_input('af_state');
    echo '<section class="'.(AF_Admin_UI::globalEnabled() ? 'af-acp-root ' : '').'af-addon-catalog">';
    AF_Admin_UI::heading('platform', 'AdvancedFunctionality', $lang->af_acp_description);
    echo '<nav class="af-acp-tabs" aria-label="'.$e($lang->af_acp_addons).'">'
        .AF_Admin_UI::tab($url, $lang->af_acp_addons, 'overview', true)
        .AF_Admin_UI::tab($url.'&af_view=theme_stylesheets', $lang->af_acp_styles, 'platform', false)
        .AF_Admin_UI::tab($url.'&af_state=pending', $lang->af_acp_recovery, 'maintenance', false);
    if (AF_Owner_Maintenance::allowed()) {
        echo AF_Admin_UI::tab($url.'&af_view=environment', $lang->af_acp_diagnostics, 'diagnostics', false);
    }
    if (function_exists('pluginloaderhub_admin_allowed') && pluginloaderhub_admin_allowed('index')
        && is_file(MYBB_ADMIN_DIR.'modules/pluginloaderhub/index.php')) {
        echo AF_Admin_UI::tab('index.php?module=pluginloaderhub', $lang->af_external_plugins, 'installation', false);
    }
    echo '<span class="af-acp-brand">'.AF_Admin_UI::badge(advancedfunctionality_info()['version']).'</span></nav>';
    echo '<form class="af-acp-actions" method="get" action="index.php">'
        .'<input type="hidden" name="module" value="advancedfunctionality">'
        .'<input type="search" name="af_search" value="'.$e($query).'" placeholder="'.$e($lang->af_acp_search).'" aria-label="'.$e($lang->af_acp_search).'">'
        .'<select name="af_state" aria-label="'.$e($lang->af_tbl_status).'"><option value="">'.$e($lang->af_acp_all).'</option>';
    foreach ($states as $key => $label) {
        echo '<option value="'.$key.'"'.($filter === $key ? ' selected' : '').'>'.$e($label).'</option>';
    }
    echo '</select><button class="af-acp-button" type="submit">'.$e($lang->af_acp_apply).'</button></form>';

    $data = AF_Admin_Environment::read()['data'];
    $settings = AF_Admin_Lifecycle::settings();
    $shown = false;
    echo '<div class="af-acp-stack">';
    foreach (AF_Admin::discoverAddons() as $meta) {
        if ($query !== '' && my_stripos($meta['name'].' '.$meta['id'], $query) === false) {
            continue;
        }
        $state = AF_Admin_Lifecycle::state($meta, $data, $settings);
        $pending = $data['pending'][$meta['id']] ?? null;
        $status = $pending ? 'pending' : $state['installation'];
        if (isset($states[$filter]) && $filter !== $status) {
            continue;
        }
        $shown = true;
        af_sync_addon_languages($meta, false);
        $icon = match ($meta['id']) {
            'adaptivethemeframework', 'advancedappearance' => 'platform',
            'advancedgameengine' => 'process',
            'advancedinventory', 'advancedshop' => 'installation',
            default => 'overview',
        };
        $tone = match ($status) {
            'enabled' => 'success',
            'pending' => 'pending',
            default => 'neutral',
        };
        echo '<article class="af-acp-panel"><header class="af-acp-panel-heading">'
            .'<span class="af-acp-iconbox">'.AF_Admin_UI::icon($icon).'</span><div class="af-addon-summary">'
            .'<h3>'.$e($meta['name']).'</h3><p>'.$e($meta['description'] ?? '').'</p></div>'
            .AF_Admin_UI::badge($states[$status], $tone).'</header>';
        echo '<div class="af-addon-footer"><div>'.$e($lang->af_lc_source.' '.($state['version'] ?? $lang->af_lc_unknown));
        if ($state['installed'] !== null) {
            echo '<br>'.$e($lang->af_lc_installed.' '.$state['installed']);
        }
        if (in_array($state['update'], ['update_available', 'older_sources'], true)) {
            echo ' '.AF_Admin_UI::badge($lang->{'af_lc_'.$state['update']}, 'pending');
        }
        echo '</div>'.AF_Admin_Lifecycle::controls($meta, $state, $settings, $pending).'</div></article>';
    }
    echo '</div>';
    if (!$shown) {
        echo '<p>'.$e($lang->af_no_addons).'</p>';
    }
    echo '</section>';
}
