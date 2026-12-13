<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

function af_fastnews_header_publish(string $revision): void
{
    global $mybb;
    if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
        throw new RuntimeException('Сессия устарела. Обновите страницу перед публикацией.');
    }
    $draft = af_fastnews_header_draft();
    if (!hash_equals($draft['revision'], $revision)) throw new RuntimeException('Черновик изменился. Обновите страницу.');
    $snapshot = ['header'=>af_fastnews_header_validate($draft['data']['header']), 'stamp'=>bin2hex(random_bytes(16))];
    $store = af_fastnews_header_store();
    $store->transaction(static function () use ($store, $snapshot, $revision): void {
        // Advance the draft revision to lock this exact snapshot against concurrent editing.
        if ($store->update('draft', $snapshot, $revision)['status'] !== 'saved') {
            throw new RuntimeException('Не удалось зафиксировать ревизию черновика.');
        }
        $published = $store->read('published', [], true);
        if ($published['source'] !== 'current'
            || $store->update('published', $snapshot, $published['revision'])['status'] !== 'saved') {
            throw new RuntimeException('Не удалось подтвердить публикацию. Действующая версия сохранена.');
        }
    });
    log_admin_action('fastnews', 'publish forum header');
    flash_message('Черновик шапки опубликован.', 'success');
}

function af_fastnews_header_publish_form(array $draft, string $url, string $actionField): void
{
    global $mybb;
    $published = af_fastnews_header_store()->read('published', []);
    $e = 'htmlspecialchars_uni';
    $active = $published['data']['header'] ?? null;
    $same = $active === $draft['data']['header'];
    $status = $published['source'] === 'previous' ? 'Используется предыдущая публикация.'
        : ($published['source'] !== 'current' ? 'Используется штатная шапка.'
            : ($same ? 'Черновик соответствует публикации.' : 'В черновике есть неопубликованные изменения.'));
    echo '<form class="af-acp-panel" method="post" action="'.$e($url).'">'
        .'<input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
        .'<input type="hidden" name="'.$e($actionField).'" value="publish">'
        .'<input type="hidden" name="publish_revision" value="'.$e($draft['revision']).'">'
        .'<p>'.$e($status).' Сначала сохраните изменения в черновик.</p>'
        .'<button class="af-acp-primary" type="submit"'.($same || $published['source'] !== 'current' ? ' disabled' : '').'>Опубликовать черновик</button></form>';
}
