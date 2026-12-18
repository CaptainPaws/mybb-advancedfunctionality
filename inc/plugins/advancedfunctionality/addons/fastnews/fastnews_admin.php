<?php
/**
 * AF Admin Controller: Fast News (внутри /addons/fastnews/)
 *
 * Две страницы:
 * 1) Контент:  index.php?module=advancedfunctionality&af_view=fastnews
 * 2) Настройки: index.php?module=advancedfunctionality&af_view=fastnews&action=settings
 *
 * Важно: контент хранится в datacache (НЕ settings.php).
 * Вставка на фронте через {$fastnews}.
 */

if (!defined('IN_MYBB')) { die('No direct access'); }

class AF_Admin_Fastnews
{
    private static function loadLanguages(): void
    {
        global $lang;
        static $loaded = false;
        if ($loaded) return;

        // MyBB sets the active ACP language as e.g. russian/admin.
        $locale = explode('/', (string)($lang->language ?? ''), 2)[0];
        foreach (af_discover_addons() as $meta) {
            if (!in_array($meta['id'], ['fastnews', 'adaptivethemeframework'], true)) continue;
            af_sync_addon_languages($meta);
            af_load_addon_lang($meta['id'], true, $locale);
        }
        $loaded = true;
    }

    public static function prepareLayout(): ?array
    {
        global $mybb;

        $action = $mybb->get_input('action');
        if ($action === 'header') {
            admin_redirect('index.php?module='.AF_PLUGIN_ID.'&af_view=fastnews&action=layout&section=banner');
        }
        if ($action === 'diagnostics') {
            self::loadLanguages();
            require_once __DIR__.'/header-diagnostics-admin.php';
            af_fastnews_diagnostics_clear_request();
            return null;
        }
        if ($action !== 'layout') return null;

        self::loadLanguages();
        require_once __DIR__.'/header-panel-render.php';
        require_once __DIR__.'/header-panel-admin.php';
        return AF_Fastnews_Panel_Admin::prepare();
    }

    public static function dispatch(?array $layout = null): void
    {
        global $mybb, $lang;

        self::loadLanguages();

        if (!function_exists('af_fastnews_get_raw')) {
            require_once MYBB_ROOT.'inc/plugins/advancedfunctionality/addons/fastnews/fastnews.php';
        }

        require_once dirname(__DIR__, 2).'/admin/ui.php';
        $title = $lang->af_fastnews_admin_title ?? 'Advanced FastNews';
        $action = $mybb->get_input('action');
        $base_url = 'index.php?module='.AF_PLUGIN_ID.'&af_view=fastnews';
        $tabs = [
            ''=>[$lang->af_fastnews_admin_quickedit ?? af_fastnews_lang('hdr_content'), 'platform'],
            'settings'=>[$lang->af_fastnews_admin_settings_tab ?? af_fastnews_lang('hdr_settings'), 'process'],
            'layout'=>[af_fastnews_lang('hdr_header_builder'), 'platform'],
            'diagnostics'=>[af_fastnews_lang('diag_title'), 'diagnostics'],
        ];
        if (!isset($tabs[$action])) $action = '';
        AF_Admin_UI::stylesheet();
        echo '<div class="af-acp-root"><nav class="af-acp-tabs" aria-label="'.htmlspecialchars_uni($title).'">';
        foreach ($tabs as $id => [$label, $icon]) {
            echo AF_Admin_UI::tab($base_url.($id === '' ? '' : '&action='.$id), $label, $icon, $action === $id);
        }
        echo '</nav>';
        if ($action === 'layout' && $layout !== null) {
            AF_Admin_UI::heading('platform', af_fastnews_lang('hdr_header_builder'), af_fastnews_lang('hdr_builder_description'));
            echo '<div class="atf-acp">';
            AF_Fastnews_Panel_Admin::render($layout);
            echo '</div>';
        } elseif ($action === 'diagnostics') {
            require_once __DIR__.'/header-diagnostics-admin.php';
            af_fastnews_diagnostics_render();
        } elseif ($action === 'settings') {
            self::render_settings($base_url);
        } else {
            self::render_content($base_url);
        }
        echo '</div>';
    }

    private static function render_content(string $base_url): void
    {
        global $mybb, $lang;

        $txt_preview = $lang->af_fastnews_admin_preview ?? af_fastnews_lang('preview');
        $txt_edit    = $lang->af_fastnews_admin_quickedit ?? af_fastnews_lang('hdr_editing');
        $txt_save    = $lang->af_fastnews_admin_save ?? af_fastnews_lang('hdr_save');
        $txt_saved   = $lang->af_fastnews_admin_saved ?? af_fastnews_lang('hdr_content_saved');

        $raw   = af_fastnews_get_raw();
        $saved = false;

        if ($mybb->request_method === 'post' && $mybb->get_input('form') === 'content') {
            verify_post_check($mybb->get_input('my_post_key'));

            $new_raw = (string)$mybb->get_input('af_fastnews_html');
            af_fastnews_set_raw($new_raw);

            $raw   = $new_raw;
            $saved = true;
        }

        if ($saved) {
            echo '<div class="success">'.htmlspecialchars_uni($txt_saved).'</div>';
        }

        // Предпросмотр
        $preview_html = '';
        if ($raw !== '') {
            $preview_html = af_fastnews_parse_message($raw);
        }

        echo '<div class="group_title">'.htmlspecialchars_uni($txt_preview).'</div>';
        echo '<div class="border_wrapper">';
        echo '  <div class="af_fastnews af-acp-panel">';
        echo        ($preview_html !== '' ? $preview_html : '<em>'
                     .htmlspecialchars_uni($lang->af_fastnews_html_desc ?? af_fastnews_lang('hdr_content_hint'))
                     .'</em>');
        echo '  </div>';
        echo '</div>';

        // Форма редактирования
        echo '<div class="group_title" style="margin-top:16px;">'.htmlspecialchars_uni($txt_edit).'</div>';
        echo '<div class="border_wrapper">';
        echo '  <form method="post" action="'.htmlspecialchars_uni($base_url).'" style="margin:0;">';
        echo '    <input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'" />';
        echo '    <input type="hidden" name="form" value="content" />';

        echo '    <div class="row">';
        echo '      <label>'.htmlspecialchars_uni($lang->af_fastnews_html ?? af_fastnews_lang('hdr_block_content')).'</label><br />';
        echo '      <textarea name="af_fastnews_html" rows="10" style="width:100%;">'.htmlspecialchars_uni($raw).'</textarea>';
        echo '      <div class="description">'.htmlspecialchars_uni(
                    $lang->af_fastnews_html_help ?? af_fastnews_lang('hdr_template_hint')
                ).'</div>';
        echo '    </div>';

        echo '    <div class="row" style="margin-top:10px; display:flex; gap:8px; align-items:center;">';
        echo '      <input type="submit" class="button" value="'.htmlspecialchars_uni($txt_save).'" />';
        echo '    </div>';

        echo '  </form>';
        echo '</div>';
    }

    private static function render_settings(string $base_url): void
    {
        global $mybb, $db, $lang;

        $txt_save  = $lang->af_fastnews_admin_save ?? af_fastnews_lang('hdr_save');
        $txt_saved = $lang->af_fastnews_admin_saved ?? af_fastnews_lang('hdr_settings_saved');

        $saved = false;

        if ($mybb->request_method === 'post' && $mybb->get_input('form') === 'settings'
            && verify_post_check($mybb->get_input('my_post_key'), true)) {

            $enabled = (int)$mybb->get_input('af_fastnews_news_enabled');
            $groups  = trim((string)$mybb->get_input('af_fastnews_visible_for'));

            af_fastnews_ensure_news_setting();
            self::update_setting('af_fastnews_news_enabled', $enabled === 1 ? '1' : '0');
            self::update_setting('af_fastnews_visible_for', $groups);
            if (is_array($mybb->input['afn_header_pages'] ?? null)) {
                af_fastnews_ensure_header_visibility_setting();
                $overrides = af_fastnews_header_visibility_overrides($mybb->input['afn_header_pages']);
                self::update_setting('af_fastnews_header_pages', json_encode((object)$overrides, JSON_THROW_ON_ERROR));
            }

            af_rebuild_and_reload_settings();

            $saved = true;
        }

        if ($saved) {
            echo '<div class="success">'.htmlspecialchars_uni($txt_saved).'</div>';
        }

        $enabled = $saved ? $enabled === 1 : af_fastnews_news_enabled();
        $groups  = (string)($mybb->settings['af_fastnews_visible_for'] ?? '');

        echo '<div class="group_title">'.htmlspecialchars_uni($lang->af_fastnews_admin_settings ?? af_fastnews_lang('hdr_settings')).'</div>';
        echo '<div class="border_wrapper">';
        echo '  <form method="post" action="'.htmlspecialchars_uni($base_url.'&action=settings').'" style="margin:0;">';
        echo '    <input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'" />';
        echo '    <input type="hidden" name="form" value="settings" />';

        // enabled
        echo '    <div class="row">';
        echo '      <label>'.htmlspecialchars_uni($lang->af_fastnews_enabled ?? af_fastnews_lang('hdr_enable_feed')).'</label><br />';
        echo '      <select name="af_fastnews_news_enabled">';
        echo '        <option value="1"'.($enabled ? ' selected="selected"' : '').'>'.$lang->yes.'</option>';
        echo '        <option value="0"'.(!$enabled ? ' selected="selected"' : '').'>'.$lang->no.'</option>';
        echo '      </select>';
        echo '      <div class="description">'.htmlspecialchars_uni($lang->af_fastnews_enabled_desc ?? af_fastnews_lang('hdr_yes_no')).'</div>';
        echo '    </div>';

        // visible_for
        echo '    <div class="row" style="margin-top:10px;">';
        echo '      <label>'.htmlspecialchars_uni($lang->af_fastnews_visible_for ?? af_fastnews_lang('hdr_group_ids_setting')).'</label><br />';
        echo '      <input type="text" name="af_fastnews_visible_for" value="'.htmlspecialchars_uni($groups).'" style="width:100%;" />';
        echo '      <div class="description">'.htmlspecialchars_uni($lang->af_fastnews_visible_for_desc ?? af_fastnews_lang('hdr_all_groups_hint')).'</div>';
        echo '    </div>';

        $escape = 'htmlspecialchars_uni';
        $visibility = af_fastnews_header_page_visibility();
        echo '<fieldset><legend>'.$escape(af_fastnews_lang('header_pages')).'</legend>'
            .'<p>'.$escape(af_fastnews_lang('header_pages_hint')).'</p>';
        foreach (af_fastnews_header_page_defaults() as $context => $default) {
            $value = $visibility[$context] ?? '';
            $options = [''=>af_fastnews_lang($default ? 'header_pages_default_on' : 'header_pages_default_off'),
                '1'=>$lang->yes, '0'=>$lang->no];
            echo '<div class="row"><label>'.$escape(af_fastnews_lang('header_page_'.$context))
                .' <select name="afn_header_pages['.$context.']">';
            foreach ($options as $key => $label) {
                echo '<option value="'.$key.'"'.((string)$key === $value ? ' selected' : '').'>'.$escape($label).'</option>';
            }
            echo '</select></label></div>';
        }
        echo '</fieldset>';

        echo '    <div class="row" style="margin-top:10px; display:flex; gap:8px; align-items:center;">';
        echo '      <input type="submit" class="button" value="'.htmlspecialchars_uni($txt_save).'" />';
        echo '    </div>';

        echo '  </form>';
        echo '</div>';
    }

    private static function update_setting(string $name, string $value): void
    {
        global $db;
        $db->update_query(
            'settings',
            ['value' => $db->escape_string($value)],
            "name='".$db->escape_string($name)."'"
        );
    }
}
