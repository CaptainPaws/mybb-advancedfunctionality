<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_fastnews_diagnostics_clear_request(): void
{
    global $mybb;
    if ($mybb->request_method !== 'post' || $mybb->get_input('diagnostic_action') !== 'clear') return;
    if (verify_post_check($mybb->get_input('my_post_key'), true) && $mybb->get_input('confirm_clear') === '1') {
        $ok = af_fastnews_diagnostic_journal(null, true) !== null;
        if ($ok) log_admin_action('fastnews', 'clear header diagnostic journal');
        flash_message(af_fastnews_lang($ok ? 'diag_cleared' : 'diag_unavailable'), $ok ? 'success' : 'error');
    } else {
        flash_message(af_fastnews_lang('diag_clear_rejected'), 'error');
    }
    http_response_code(303);
    admin_redirect(af_fastnews_diagnostic_url());
}

function af_fastnews_diagnostics_render(): void
{
    global $mybb;
    $e = 'htmlspecialchars_uni';
    $t = 'af_fastnews_lang';
    $id = strtolower(trim($mybb->get_input('diagnostic_id')));
    $category = $mybb->get_input('diagnostic_category');
    $categories = [''=>'diag_all', 'save'=>'diag_save', 'publication'=>'diag_publication',
        'preview'=>'diag_preview', 'frontend'=>'diag_frontend', 'migration'=>'diag_migration'];

    AF_Admin_UI::heading('diagnostics', $t('diag_title'), $t('diag_hint', AF_FASTNEWS_DIAGNOSTIC_LIMIT));
    echo '<form class="af-acp-actions" method="get" action="index.php">'
        .'<input type="hidden" name="module" value="'.$e(AF_PLUGIN_ID).'">'
        .'<input type="hidden" name="af_view" value="fastnews"><input type="hidden" name="action" value="diagnostics">'
        .'<label>'.$e($t('diagnostic_id')).' <input name="diagnostic_id" maxlength="16" value="'.$e(substr($id, 0, 16)).'"></label>'
        .'<label>'.$e($t('diag_stage')).' <select name="diagnostic_category">';
    foreach ($categories as $value => $label) {
        echo '<option value="'.$e($value).'"'.($category === $value ? ' selected' : '').'>'.$e($t($label)).'</option>';
    }
    echo '</select></label><button>'.$e($t('diag_search')).'</button></form>';

    echo '<section class="af-acp-panel"><h2>'.$e($t('diag_fs_title')).'</h2>'
        .'<p>'.$e($t('diag_fs_hint')).'</p>'
        .'<a href="'.$e(af_fastnews_diagnostic_url($id).'&probe_dependencies=1#renderer-dependencies').'"'
        .' id="renderer-dependencies">'.$e($t('diag_fs_probe')).'</a>';
    if ($mybb->get_input('probe_dependencies') === '1') {
        require_once __DIR__.'/header-dependencies-admin.php';
        af_fastnews_diagnostic_copy(af_fastnews_dependency_report(), 24, true);
    }
    echo '</section>';

    $ticket = af_fastnews_header_trace_ticket(intdiv(TIME_NOW, 900));
    if ($ticket !== '') {
        echo '<section class="af-acp-panel"><h2>'.$e($t('diag_header_placement')).'</h2>'
            .'<p>'.$e($t('diag_header_placement_hint')).'</p>';
        af_fastnews_diagnostic_copy(['afn_header_trace='.$ticket], 1, true);
        echo '</section>';
    }

    $entries = af_fastnews_diagnostic_journal();
    if ($entries === null) {
        echo '<p class="error" role="alert">'.$e($t('diag_unavailable')).'</p>';
    } else {
        $shown = 0;
        foreach ($entries as $entry) {
            if (($id !== '' && $entry['error_id'] !== $id)
                || ($category !== '' && af_fastnews_diagnostic_category($entry['stage']) !== $category)) continue;
            af_fastnews_diagnostic_render($entry, $id !== '');
            $shown++;
        }
        if (!$shown) echo '<p>'.$e($t($id === '' ? 'diag_empty' : 'diag_not_found')).'</p>';
    }
    if ($entries === null || $entries) {
        echo '<form class="af-acp-panel" method="post" action="'.$e(af_fastnews_diagnostic_url()).'">'
            .'<input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
            .'<label><input type="checkbox" name="confirm_clear" value="1" required> '.$e($t('diag_clear_confirm')).'</label> '
            .'<button name="diagnostic_action" value="clear">'.$e($t('diag_clear')).'</button></form>';
    }
    echo '<script src="'.$e(af_asset_build_url('/inc/plugins/advancedfunctionality/addons/fastnews/assets/header-diagnostics.js')).'" defer></script>';
}

function af_fastnews_diagnostic_render(array $entry, bool $open): void
{
    $e = 'htmlspecialchars_uni';
    $t = 'af_fastnews_lang';
    $date = my_date('Y-m-d H:i:s', (int)$entry['recorded_at']);
    $message = $entry['message'];
    $dependency = af_fastnews_diagnostic_dependency($message);
    if ($dependency !== null) {
        $key = match ($dependency[0]) {
            'missing or inaccessible' => 'diag_dependency_missing',
            'not readable' => 'diag_dependency_unreadable',
            'could not be opened' => 'diag_dependency_open_failed',
        };
        $message = $t($key, $dependency[1]);
    }
    $rows = [
        'diagnostic_id'=>$entry['error_id'], 'diag_date'=>$date, 'diag_stage'=>$entry['stage'],
        'diag_exception'=>$entry['exception'], 'diag_message'=>$message ?: $t('diag_message_omitted'),
        'diag_file'=>$entry['file'] ?: '—', 'diag_line'=>(string)$entry['line'],
        'diag_context'=>json_encode((object)$entry['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ];
    echo '<details class="af-acp-panel"'.($open ? ' open' : '').'><summary>'
        .$e($date).' · <code>'.$e($entry['error_id']).'</code> · '.$e($entry['stage']).'</summary><dl>';
    $copy = [];
    foreach ($rows as $label => $value) {
        echo '<dt>'.$e($t($label)).'</dt><dd><code>'.$e($value).'</code></dd>';
        $copy[] = $t($label).': '.$value;
    }
    echo '</dl>';
    af_fastnews_diagnostic_copy($copy, 7);
    echo '</details>';
}

function af_fastnews_diagnostic_copy(array $lines, int $rows, bool $visible = false): void
{
    $e = 'htmlspecialchars_uni';
    $t = 'af_fastnews_lang';
    echo '<div data-afn-diagnostic-copy'.($visible ? ' data-keep-visible' : '').' data-copied="'.$e($t('diag_copied')).'" data-select="'.$e($t('diag_copy_manual')).'">'
        .'<button type="button" hidden>'.$e($t('diag_copy')).'</button>'
        .'<textarea readonly aria-label="'.$e($t('diag_copy')).'" rows="'.$rows.'">'
        .htmlspecialchars(implode("\n", $lines), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</textarea>'
        .'<p role="status"></p></div>';
}
