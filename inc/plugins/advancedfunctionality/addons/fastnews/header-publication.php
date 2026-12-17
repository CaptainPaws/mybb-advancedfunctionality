<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_fastnews_header_publish(string $revision, string $publishedRevision): void
{
    global $mybb;
    if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
        throw new RuntimeException(af_fastnews_lang('hdr_publish_session_expired'));
    }
    $draft = af_fastnews_header_draft();
    if (!hash_equals($draft['revision'], $revision)) throw new RuntimeException(af_fastnews_lang('hdr_draft_changed'));
    $snapshot = ['header'=>af_fastnews_header_validate($draft['data']['header']), 'stamp'=>bin2hex(random_bytes(16))];
    $store = af_fastnews_header_store();
    $committedRevision = $store->transaction(static function () use ($store, $snapshot, $revision, $publishedRevision): string {
        // Advance the draft revision to lock this exact snapshot against concurrent editing.
        if ($store->update('draft', $snapshot, $revision)['status'] !== 'saved') {
            throw new RuntimeException(af_fastnews_lang('hdr_draft_lock_failed'));
        }
        $published = $store->read('published', [], true);
        if ($published['source'] !== 'current' || !hash_equals($published['revision'], $publishedRevision)) {
            throw new RuntimeException('FastNews publication revision mismatch: '.$published['source'].' / '.($published['reason'] ?? 'conflict'));
        }
        $result = $store->update('published', $snapshot, $publishedRevision);
        if ($result['status'] !== 'saved') {
            throw new RuntimeException('FastNews publication write failed: '.$result['status']);
        }
        return $result['revision'];
    });
    log_admin_action('fastnews', 'publish forum header', $committedRevision);
    flash_message(af_fastnews_lang('header_published_revision').' '.substr($committedRevision, 0, 8), 'success');
}

function af_fastnews_header_restore(string $revision): void
{
    global $mybb;
    if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
        throw new RuntimeException(af_fastnews_lang('hdr_restore_session_expired'));
    }
    $store = af_fastnews_header_store();
    $previous = $store->previous('published');
    if ($previous === null || !hash_equals($previous['revision'], $revision)) {
        throw new RuntimeException(af_fastnews_lang('hdr_previous_unavailable'));
    }
    $snapshot = ['header'=>af_fastnews_header_validate($previous['data']['header']), 'stamp'=>bin2hex(random_bytes(16))];
    if ($store->update('published', $snapshot, $revision)['status'] !== 'saved') {
        throw new RuntimeException(af_fastnews_lang('hdr_restore_unconfirmed'));
    }
    log_admin_action('fastnews', 'restore forum header');
    flash_message(af_fastnews_lang('hdr_previous_restored'), 'success');
}

function af_fastnews_header_actions(array $draft, string $url, bool $editing, string $editorId = 'fastnews-block-editor'): void
{
    global $mybb;
    $store = af_fastnews_header_store();
    $published = $store->read('published', []);
    $previous = null;
    try {
        $previous = $store->previous('published');
    } catch (RuntimeException $error) {
        af_fastnews_header_diagnostic('read_previous_publication', $error, ['revision'=>$published['revision'] ?? null]);
        // The available actions depend on a verified revision.
    }

    $e = 'htmlspecialchars_uni';
    $active = $published['data']['header'] ?? null;
    $same = $active === $draft['data']['header'];
    $canPublish = $published['source'] === 'current' && !$same;
    $canRestore = $published['source'] === 'current' && $previous !== null
        && $previous['revision'] === $published['revision'];
    $status = $published['source'] === 'previous' ? af_fastnews_lang('hdr_using_previous')
        : ($published['source'] !== 'current' ? af_fastnews_lang('hdr_using_default')
            : ($same ? af_fastnews_lang('hdr_draft_matches') : af_fastnews_lang('hdr_unpublished_changes')));

    echo '<form class="af-acp-panel af-fastnews-header-actions" method="post" action="'.$e($url).'">'
        .'<input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
        .'<input type="hidden" name="publish_revision" value="'.$e($draft['revision']).'">'
        .'<input type="hidden" name="revision" value="'.$e($draft['revision']).'">'
        .'<input type="hidden" name="published_revision" value="'.$e($published['revision'] ?? '').'">'
        .'<p>'.$e($status).'</p><p>'
        .$e(af_fastnews_lang('draft')).' <code>'.$e(substr($draft['revision'], 0, 8)).'</code> · '
        .$e(af_fastnews_lang('published')).' '
        .(empty($published['revision']) ? '—' : '<code>'.$e(substr($published['revision'], 0, 8)).'</code>')
        .'</p><div class="af-acp-actions">'
        .'<button class="af-acp-primary" type="submit" name="op"'.($editing ? ' form="'.$e($editorId).'" value="save"' : ' value="save_layout"').'>'.htmlspecialchars_uni(af_fastnews_lang('hdr_save_draft')).'</button>'
        .'<button type="submit" name="op" value="publish"'.(!$canPublish ? ' disabled' : '').'>'.htmlspecialchars_uni(af_fastnews_lang('hdr_publish')).'</button>'
        .AF_Admin_UI::link($url, af_fastnews_lang('hdr_discard'))
        .'<button type="submit" name="op" value="restore"'.(!$canRestore ? ' disabled' : '').'>'.htmlspecialchars_uni(af_fastnews_lang('hdr_restore_action')).'</button>'
        .'</div></form>';
}
