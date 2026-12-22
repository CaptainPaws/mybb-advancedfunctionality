<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_atf_admin_family_select(string $name, string $label, array $options, string $selected): string
{
    $e = 'af_atf_header_escape';
    $html = '<label>'.$e($label).' <select name="'.$e($name).'">';
    foreach ($options as $value => $text) {
        $html .= '<option value="'.$e((string)$value).'"'.((string)$value === $selected ? ' selected' : '').'>'.$e($text).'</option>';
    }
    return $html.'</select></label>';
}

/** ACP visual-family preview: whole composition through the shared ATF renderer.
 *  Switching the preview never writes forum settings or user preferences. */
function af_atf_admin_visual_families_dispatch(): void
{
    global $mybb;
    $e = 'af_atf_header_escape';
    $t = 'af_atf_header_lang';
    $registry = af_atf_visual_family_registry();
    $base = AF_Admin_Adaptivethemeframework::url('families');

    if (!af_atf_can_preview_families()) error_no_permission();
    $previewFamilies = af_atf_previewable_visual_families();
    $public = af_atf_ready_visual_families();
    $default = af_atf_default_visual_family();
    if ($mybb->request_method === 'post') {
        global $db;
        if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
            flash_message($t('vf_invalid'), 'error');
            admin_redirect($base);
            return;
        }
        $id = $mybb->get_input('atf_preview_family');
        $action = $mybb->get_input('atf_action');
        $policy = af_atf_family_public_policy();
        $settings = [];
        if ($action === 'default' && isset($public[$id])) {
            $settings['af_atf_visual_family_default'] = $id;
        } elseif ($action === 'publish' && isset($previewFamilies[$id])) {
            $policy['public'] = array_values(array_unique([...$policy['public'], $id]));
            if ($id === 'gothic') $policy['gothic_integrated'] = true;
            $settings['af_atf_visual_family_public'] = json_encode($policy);
        } elseif ($action === 'unpublish' && isset($public[$id]) && $id !== $default && count($public) > 1) {
            $policy['public'] = array_values(array_diff($policy['public'], [$id]));
            $settings['af_atf_visual_family_public'] = json_encode($policy);
        }
        if ($settings) {
            af_atf_ensure_visual_family_default_setting();
            foreach ($settings as $key => $value) {
                $db->update_query('settings', ['value'=>$db->escape_string($value)], "name='".$db->escape_string($key)."'");
            }
            af_rebuild_and_reload_settings();
            flash_message($t('vf_saved'), 'success');
        } else {
            flash_message($t('vf_invalid'), 'error');
        }
        admin_redirect(AF_Admin_Adaptivethemeframework::url('families', ['atf_preview_family'=>$id]));
        return;
    }

    echo '<div class="af-atf-family-grid">';
    foreach ($registry as $id => $profile) {
        $label = $e($profile['label']);
        $available = isset($previewFamilies[$id]);
        $published = isset($public[$id]);
        echo '<article class="af-acp-panel af-atf-family-card">'.af_atf_family_thumbnail($id).'<h3>'.$label.'</h3>'
            .'<p>'.$e($t('vf_description_'.$id)).'</p><p>'.$e($t($available ? 'vf_integrated' : 'vf_missing'))
            .' · '.$e($t($published ? ($id === 'gothic' && empty(af_atf_family_public_policy()['gothic_integrated']) ? 'vf_gothic_baseline' : 'vf_public') : 'vf_experimental'))
            .($id === $default ? ' · '.$e($t('vf_default')) : '').'</p><div class="af-acp-actions">';
        if ($available) {
            echo '<a href="'.$e(AF_Admin_Adaptivethemeframework::url('families',
                ['atf_preview_family'=>$id] + array_intersect_key($mybb->input, array_flip(['atf_preview_viewport','atf_preview_layout','atf_preview_scheme','atf_preview_design','accent']))).'#atf-family-preview').'">'.$e($t('vf_preview')).'</a>';
        }
        echo '<form method="post" action="'.$e($base).'"><input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
            .'<input type="hidden" name="atf_preview_family" value="'.$e($id).'">';
        if ($published && $id !== $default) {
            echo '<button name="atf_action" value="default">'.$e($t('vf_make_default')).'</button>'
                .'<button name="atf_action" value="unpublish">'.$e($t('vf_unpublish')).'</button>';
        }
        if ($available && (!$published || ($id === 'gothic' && empty(af_atf_family_public_policy()['gothic_integrated'])))) {
            echo '<button name="atf_action" value="publish">'.$e($t('vf_publish')).'</button>';
        }
        echo '</form></div></article>';
    }
    echo '</div>';

    af_atf_admin_visual_family_preview();
}

/** Shared sandboxed Legacy composition, including the Studio catalog route. */
function af_atf_admin_visual_family_preview(string $studioFamily = ''): void
{
    global $mybb;
    $e = 'af_atf_header_escape';
    $t = 'af_atf_header_lang';
    $registry = af_atf_visual_family_registry();
    $previewFamilies = af_atf_previewable_visual_families();
    $public = af_atf_ready_visual_families();
    if (!af_atf_can_preview_families() || (!$previewFamilies && !$public)) return;
    $choices = [
        'atf_preview_family'=>array_keys($previewFamilies + $public),
        'atf_preview_design'=>['public', 'integrated'],
        'atf_preview_viewport'=>['desktop', 'tablet', 'mobile', 'full'],
        'atf_preview_layout'=>['grid', 'full'],
        'atf_preview_scheme'=>['dark', 'light'],
    ];
    $context = [];
    foreach ($choices as $key => $values) {
        $value = $key === 'atf_preview_family' && $studioFamily !== '' ? $studioFamily : $mybb->get_input($key);
        $fallback = $key === 'atf_preview_family' && in_array(af_atf_active_visual_family(), $values, true)
            ? af_atf_active_visual_family() : $values[0];
        $context[$key] = in_array($value, $values, true) ? $value : $fallback;
    }
    $policy = af_atf_style_policy();
    $accent = (string)$mybb->get_input('accent');
    if (!isset($policy['presets'][$accent])) $accent = $policy['defaults']['accent'];
    $preset = $policy['presets'][$accent];
    $family = $context['atf_preview_family'];
    $integrated = $context['atf_preview_design'] === 'integrated' || !isset($public[$family]);
    $previewable = isset(($integrated ? $previewFamilies : $public)[$family]);
    echo '<section class="af-acp-panel atf-acp-card"><h3>'.$e($t('vf_preview')).'</h3>'
        .'<p>'.$e($t('visual_family_preview_hint')).'</p>';
    echo '<form class="af-acp-actions" method="get" action="index.php#atf-family-preview">'
        .'<input type="hidden" name="module" value="advancedfunctionality">'
        .'<input type="hidden" name="af_view" value="adaptivethemeframework">'
        .'<input type="hidden" name="atf_tab" value="'.($studioFamily !== '' ? 'studio' : 'families').'">';
    echo af_atf_admin_family_select('atf_preview_family', $t('visual_family_preview_tab'), array_map(static fn(array $p): string => $p['label'], $previewFamilies + $public), $family)
        .af_atf_admin_family_select('atf_preview_design', $t('vf_design'), [
            'public'=>$t('vf_public_design'), 'integrated'=>$t('vf_integrated_design'),
        ], $context['atf_preview_design'])
        .af_atf_admin_family_select('atf_preview_viewport', $t('vf_viewport'), [
            'desktop'=>$t('vf_desktop'), 'tablet'=>$t('vf_tablet'), 'mobile'=>$t('vf_mobile'), 'full'=>$t('vf_full'),
        ], $context['atf_preview_viewport'])
        .af_atf_admin_family_select('atf_preview_layout', $t('vf_layout'), ['grid'=>'Grid', 'full'=>'Full-width'], $context['atf_preview_layout'])
        .af_atf_admin_family_select('atf_preview_scheme', $t('vf_scheme'), ['dark'=>$t('vf_dark'), 'light'=>$t('vf_light')], $context['atf_preview_scheme'])
        .af_atf_admin_family_select('accent', $t('vf_accent'), array_map(static fn(array $item): string => $item['label'], $policy['presets']), $accent)
        .'<button type="submit">'.$e($t('vf_preview')).'</button></form>';

    if ($studioFamily === '' && isset($previewFamilies[$family])) {
        $expiry = (string)(TIME_NOW + 900);
        echo '<form method="post" target="_blank" rel="noopener" action="'.$e(af_atf_family_preview_endpoint()).'">'
            .'<input type="hidden" name="ticket_expiry" value="'.$e($expiry).'">'
            .'<input type="hidden" name="ticket" value="'.$e(af_atf_family_acp_ticket($family, $expiry)).'">'
            .'<button name="family" value="'.$e($family).'">'.$e($t('vf_live')).'</button></form>';
    }

    if (!$previewable) {
        echo '<p class="error" role="alert" id="atf-family-preview">'.$e($t('visual_family_not_ready', $registry[$family]['label'] ?? $family)).'</p>';
        echo '</section>';
        return;
    }
    try {
        require_once __DIR__.'/preview-composition.php';
        af_atf_with_family_render_mode($integrated, static function () use (&$document, $family, $context, $preset): void {
            $markup = af_atf_preview_composition_markup($family);
            $document = af_atf_preview_composition_document($markup, $preset, $family, $context['atf_preview_viewport'], $context['atf_preview_scheme'], $context['atf_preview_layout']);
        });
        $width = ['desktop'=>'1440px', 'tablet'=>'834px', 'mobile'=>'390px', 'full'=>'100%'][$context['atf_preview_viewport']];
        echo '<div id="atf-family-preview" class="atf-acp-preview-surface" style="overflow:auto;padding:.6rem;background:var(--atf-color-page,#060c15)">'
            .'<iframe title="'.$e($t('visual_family_preview_tab')).'" sandbox style="width:'.$width.';max-width:none;height:80vh;border:1px solid #3a485b;border-radius:3px;background:#060c15" '
            .'srcdoc="'.htmlspecialchars($document, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true).'"></iframe></div>';
    } catch (Throwable $error) {
        error_log('[ATF] Family preview failed: '.get_class($error));
        echo '<p class="error" role="alert">'.$e($t('vf_preview_failed')).'</p>';
    }
    echo '</section>';
}
