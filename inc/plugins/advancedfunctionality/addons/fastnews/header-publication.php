<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_fastnews_header_publish(string $revision, string $publishedRevision): void
{
    global $mybb;
    if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
        throw new RuntimeException('Сессия устарела. Обновите страницу перед публикацией.');
    }
    $draft = af_fastnews_header_draft();
    if (!hash_equals($draft['revision'], $revision)) throw new RuntimeException('Черновик изменился. Обновите страницу.');
    $snapshot = ['header'=>af_fastnews_header_validate($draft['data']['header']), 'stamp'=>bin2hex(random_bytes(16))];
    $store = af_fastnews_header_store();
    $committedRevision = $store->transaction(static function () use ($store, $snapshot, $revision, $publishedRevision): string {
        // Advance the draft revision to lock this exact snapshot against concurrent editing.
        if ($store->update('draft', $snapshot, $revision)['status'] !== 'saved') {
            throw new RuntimeException('Не удалось зафиксировать ревизию черновика.');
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
    flash_message(af_fastnews_builder_text('Шапка опубликована. Ревизия', 'Header published. Revision').' '.substr($committedRevision, 0, 8), 'success');
}

function af_fastnews_header_restore(string $revision): void
{
    global $mybb;
    if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
        throw new RuntimeException('Сессия устарела. Обновите страницу перед восстановлением.');
    }
    $store = af_fastnews_header_store();
    $previous = $store->previous('published');
    if ($previous === null || !hash_equals($previous['revision'], $revision)) {
        throw new RuntimeException('Предыдущая публикация недоступна или версия уже изменилась.');
    }
    $snapshot = ['header'=>af_fastnews_header_validate($previous['data']['header']), 'stamp'=>bin2hex(random_bytes(16))];
    if ($store->update('published', $snapshot, $revision)['status'] !== 'saved') {
        throw new RuntimeException('Восстановление публикации не подтверждено.');
    }
    log_admin_action('fastnews', 'restore forum header');
    flash_message('Предыдущая публикация восстановлена. Черновик сохранён.', 'success');
}

function af_fastnews_header_actions(array $draft, string $url, bool $editing): void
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
    $status = $published['source'] === 'previous' ? 'Используется предыдущая публикация.'
        : ($published['source'] !== 'current' ? 'Используется штатная шапка.'
            : ($same ? 'Черновик соответствует публикации.' : 'В черновике есть неопубликованные изменения.'));

    echo '<form class="af-acp-panel af-fastnews-header-actions" method="post" action="'.$e($url).'">'
        .'<input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
        .'<input type="hidden" name="publish_revision" value="'.$e($draft['revision']).'">'
        .'<input type="hidden" name="revision" value="'.$e($draft['revision']).'">'
        .'<input type="hidden" name="published_revision" value="'.$e($published['revision'] ?? '').'">'
        .'<p>'.$e($status).'</p><p>'
        .$e(af_fastnews_builder_text('Черновик', 'Draft')).' <code>'.$e(substr($draft['revision'], 0, 8)).'</code> · '
        .$e(af_fastnews_builder_text('Публикация', 'Published')).' '
        .(empty($published['revision']) ? '—' : '<code>'.$e(substr($published['revision'], 0, 8)).'</code>')
        .'</p><div class="af-acp-actions">'
        .'<button class="af-acp-primary" type="submit" name="op"'.($editing ? ' form="fastnews-block-editor" value="save"' : ' value="save_layout"').'>Сохранить черновик</button>'
        .'<button type="submit" name="op" value="publish"'.(!$canPublish ? ' disabled' : '').'>Опубликовать</button>'
        .AF_Admin_UI::link($url, 'Отменить изменения')
        .'<button type="submit" name="op" value="restore"'.(!$canRestore ? ' disabled' : '').'>Восстановить предыдущую опубликованную версию</button>'
        .'</div></form>';
}
