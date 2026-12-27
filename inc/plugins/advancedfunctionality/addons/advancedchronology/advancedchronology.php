<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

foreach (['storage', 'calendar', 'access', 'episodes', 'participants', 'turns', 'posts', 'recovery', 'read', 'notifications'] as $module) {
    require_once __DIR__.'/modules/'.$module.'.php';
}

function af_achron_t(string $key): string
{
    global $lang, $mybb;
    $property = 'af_achron_'.$key;
    if (isset($lang->{$property}) && $lang->{$property} !== '') {
        return (string)$lang->{$property};
    }

    static $dictionary;
    $dictionary ??= require __DIR__.'/language.php';
    $locale = (string)($lang->language ?? $mybb->settings['bblanguage'] ?? 'english');
    return $dictionary[$key][str_starts_with($locale, 'russian') ? 1 : 0] ?? $key;
}

function af_achron_e(string $value): string
{
    return htmlspecialchars_uni($value);
}

function af_advancedchronology_install(): bool
{
    return af_advancedchronology_upgrade();
}

function af_advancedchronology_upgrade(): bool
{
    if (!defined('IN_ADMINCP') || !IN_ADMINCP) {
        return false;
    }
    $routes = ['chronology.php', 'episodechecker.php'];
    foreach ($routes as $route) {
        $path = MYBB_ROOT.$route;
        if (is_link($path) || (file_exists($path) && !af_achron_owns_route($route))) {
            throw new RuntimeException('ACHRON_ROUTE_CONFLICT: '.$route);
        }
    }
    AF_AchronStorage::install();
    foreach ($routes as $route) {
        $seed = __DIR__.'/assets/'.$route;
        if (!is_file($seed) || !af_achron_copy_route($seed, MYBB_ROOT.$route, af_achron_owns_route($route))) {
            throw new RuntimeException('ACHRON_ROUTE_UNAVAILABLE: '.$route);
        }
    }
    return true;
}

function af_achron_owns_route(string $route): bool
{
    $target = MYBB_ROOT.$route;
    $seed = __DIR__.'/assets/'.$route;
    if (!is_file($target) || !is_file($seed) || is_link($target)) {
        return false;
    }
    $content = file_get_contents($target);
    return $content !== false && str_contains($content, "define('AF_ACHRON_ROUTE_OWNER', 'advancedchronology');");
}

function af_achron_copy_route(string $seed, string $target, bool $owned): bool
{
    $source = file_get_contents($seed);
    if ($owned && $source === file_get_contents($target)) {
        return true;
    }
    if ($owned) {
        $temp = tempnam(dirname($target), '.af-achron-');
        if (!$temp || $source === false) {
            return false;
        }
        try {
            return file_put_contents($temp, $source) === strlen($source) && chmod($temp, 0644) && rename($temp, $target);
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
    $file = $source !== false ? @fopen($target, 'xb') : false;
    if (!$file) {
        return false;
    }
    $written = fwrite($file, $source);
    fclose($file);
    if ($written !== strlen($source)) {
        @unlink($target);
        return false;
    }
    return true;
}

function af_advancedchronology_deactivate(): void
{
    foreach (['chronology.php', 'episodechecker.php'] as $route) {
        if (af_achron_owns_route($route) && !unlink(MYBB_ROOT.$route)) {
            throw new RuntimeException('ACHRON_ROUTE_REMOVE_FAILED: '.$route);
        }
    }
}

function af_advancedchronology_uninstall(): void
{
    af_advancedchronology_deactivate();
}

function af_advancedchronology_page(string $page): void
{
    if (!af_is_addon_enabled('advancedchronology') || !AF_AchronStorage::ready()) {
        error(af_achron_t('schema_unavailable'));
    }
    require_once __DIR__.'/modules/presentation.php';
    if ($page === 'chronology' && $GLOBALS['mybb']->get_input('action') === 'manage') {
        af_achron_manage_page();
        return;
    }
    af_achron_render_page($page);
}

function af_advancedchronology_init(): void
{
    global $plugins;
    $plugins->add_hook('datahandler_post_validate_thread', 'af_achron_validate_topic', 100);
    $plugins->add_hook('datahandler_post_validate_post', 'af_achron_validate_topic', 100);
    $plugins->add_hook('datahandler_post_insert_thread_end', 'af_achron_new_topic', 100);
    $plugins->add_hook('datahandler_post_insert_post', 'af_achron_capture_reply', 100);
    $plugins->add_hook('datahandler_post_insert_post_end', 'af_achron_reply_saved', 100);
    $plugins->add_hook('datahandler_post_update_end', 'af_achron_post_edited', 100);
    $plugins->add_hook('datahandler_post_insert_merge', 'af_achron_merged_reply', 100);
    foreach (['approve_posts', 'unapprove_posts', 'delete_post', 'soft_delete_posts', 'restore_posts'] as $hook) {
        $plugins->add_hook('class_moderation_'.$hook, 'af_achron_moderated_posts', 100);
    }
    foreach (['approve_threads', 'unapprove_threads', 'delete_thread', 'soft_delete_threads', 'restore_threads'] as $hook) {
        $plugins->add_hook('class_moderation_'.$hook, 'af_achron_moderated_threads', 100);
    }
    foreach (['move_simple', 'move_thread_redirect', 'move_threads', 'merge_threads', 'split_posts', 'merge_posts'] as $hook) {
        $plugins->add_hook('class_moderation_'.$hook, 'af_achron_relocated', 100);
    }
    $plugins->add_hook('global_end', 'af_achron_register_slot');
    $plugins->add_hook('af_advancedmenu_custom_badge', 'af_achron_menu_badge');
    $plugins->add_hook('showthread_end', 'af_achron_showthread_fallback', 150);
    $plugins->add_hook('pre_output_page', 'af_achron_reply_control', 100);
}

function af_advancedchronology_xmlhttp_init(): void
{
    global $mybb, $plugins;
    if ($mybb->get_input('action') === 'edit_post' && $mybb->get_input('do') === 'update_post') {
        $plugins->add_hook('datahandler_post_update_end', 'af_achron_post_edited', 100);
        $plugins->add_hook('class_moderation_unapprove_posts', 'af_achron_moderated_posts', 100);
    }
}

function af_achron_merged_reply(&$handler): void
{
    $pid = (int)($handler->return_values['pid'] ?? 0);
    if ($pid > 0) {
        af_achron_observe(static fn() => af_achron_post_history($pid, 'merged_reply'));
    }
}

function af_achron_register_slot(): void
{
    if (function_exists('af_adaptivethemeframework_register_component') && defined('THIS_SCRIPT') && THIS_SCRIPT === 'showthread.php') {
        af_adaptivethemeframework_register_component([
            'owner' => 'advancedchronology', 'key' => 'episode_information',
            'slot' => 'thread.before_posts', 'renderer' => 'af_achron_thread_slot',
        ]);
    }
}

function af_achron_post_sync_available(array $context): bool
{
    return AF_AchronStorage::ready() && af_achron_is_game_forum($context['fid']);
}

function af_achron_post_sync_turn(array $episode): int
{
    return $episode['state'] === 'active' && $episode['issue'] === '' && (string)$episode['closed'] === '0'
        ? (int)$episode['current_id'] : 0;
}

function af_achron_post_sync_read(array $context): array
{
    $episode = af_achron_chronology_data([], null, $context['tid'])['rows'][0] ?? null;
    if (!$episode) {
        return [];
    }
    $turn = af_achron_post_sync_turn($episode);
    $roster = af_achron_rosters([(int)$episode['id']], af_achron_uid(), true)[(int)$episode['id']] ?? [];
    $own = array_filter($roster, static fn(array $member): bool => (int)$member['account_uid'] === af_achron_uid());
    $manager = af_achron_can_manage($episode) || (bool)array_filter($own,
        static fn(array $member): bool => $member['role'] === 'gm' && $member['status'] === 'active');
    return [
        'state' => $episode['state'],
        'state_label' => af_achron_t($episode['state']),
        'current' => isset($roster[$turn]) ? (string)$turn : '0',
        'revision' => (string)$episode['revision'],
        'skip' => $turn && ($manager || isset($own[$turn])) ? '1' : '0',
        'issue' => $episode['issue'] === '' ? '' : af_achron_t($episode['issue']),
    ];
}

function af_achron_thread_slot(array $context): string
{
    require_once __DIR__.'/modules/presentation.php';
    return af_achron_render_panel((int)($context['tid'] ?? 0));
}

function af_achron_showthread_fallback(): void
{
    global $posts, $thread, $templates, $atf_thread_before_posts;
    $source = (string)$templates->get('showthread', 0, 0);
    if (str_contains($source, '{$atf_thread_before_posts}') && str_contains((string)$atf_thread_before_posts, 'data-achron-panel')) {
        return;
    }
    $panel = af_achron_thread_slot(['tid' => $thread['tid'] ?? 0]);
    if ($panel !== '') {
        // Stock showthread places the rendered posts in a freestanding div.
        $posts = $panel.(string)$posts;
    }
}

function af_achron_reply_control(string &$page): void
{
    if (str_contains($page, 'data-achron-page=') || str_contains($page, 'data-achron-panel')) {
        require_once __DIR__.'/modules/presentation.php';
        af_achron_assets($page);
    }
    if (!defined('THIS_SCRIPT') || !in_array(THIS_SCRIPT, ['showthread.php', 'newreply.php'], true)
        || !str_contains($page, '</form>') || !af_achron_uid()) {
        return;
    }
    $thread = $GLOBALS['thread'] ?? [];
    if (empty($thread['tid']) || !AF_AchronStorage::ready() || !af_achron_is_game_forum((int)$thread['fid'])
        || !af_achron_can_reply($thread) || !($episode = af_achron_episode_for_thread((int)$thread['tid']))) {
        return;
    }
    require_once __DIR__.'/modules/presentation.php';
    $label = af_achron_select('af_achron_post_kind', 'post_kind', [
        'ic' => af_achron_t('ic'), 'ooc' => af_achron_t('ooc'), 'gm' => af_achron_t('gm_post'),
    ], 'ic');
    $characters = [0 => af_achron_t('any')];
    foreach (af_achron_rosters([(int)$episode['id']], af_achron_uid())[(int)$episode['id']] ?? [] as $member) {
        if ((int)$member['account_uid'] === af_achron_uid()) {
            $characters[(int)$member['character_id']] = $member['name'];
        }
    }
    if (count($characters) > 2) {
        $label .= af_achron_select('af_achron_character', 'character', $characters, '0');
    }
    $page = (string)preg_replace_callback('~<form\b[^>]*\baction=["\x27][^"\x27]*\bnewreply\.php(?:[?"\x27])[^>]*>.*?</form>~is',
        static function (array $match) use ($label): string {
            if (!str_contains($match[0], 'do_newreply') || str_contains($match[0], 'af_achron_post_kind')) {
                return $match[0];
            }
            $input = '<div class="achron-reply-options">'.$label.'</div>';
            if (preg_match('~<textarea\b~i', $match[0], $textarea, PREG_OFFSET_CAPTURE)) {
                $at = $textarea[0][1];
                return substr_replace($match[0], $input, $at, 0);
            }
            return substr($match[0], 0, -7).$input.'</form>';
        }, $page);
}

function af_achron_menu_badge(array &$badge): void
{
    if (af_achron_uid() <= 0 || $badge['url'] !== af_advancedmenu_normalize_url('episodechecker.php')) {
        return;
    }
    af_achron_observe(static function () use (&$badge): void {
        $badge['count'] = af_achron_my_turn_count();
        $badge['label'] = af_achron_t('mine').' '.$badge['count'];
    });
}

function af_achron_my_turn_count(): int
{
    static $count;
    if ($count !== null) {
        return $count;
    }
    $uid = af_achron_uid();
    if ($uid <= 0 || !AF_AchronStorage::ready() || !af_achron_config()['checker']) {
        return $count = 0;
    }
    $bindings = af_achron_checker_bindings([$uid]);
    if (!$bindings) {
        return $count = 0;
    }
    $valid = af_achron_binding_predicate($bindings, 'p');
    $row = AF_AchronStorage::row('SELECT COUNT(*) AS total'.af_achron_from().' JOIN '.
        AF_AchronStorage::table('participant')." p ON p.id=e.current_id AND p.episode_id=e.id
        WHERE ".af_achron_read_where()." AND e.state='active' AND e.mode IN ('fixed','gm') AND e.issue=''
        AND t.closed='0' AND p.status='active' AND p.account_uid=? AND $valid", [$uid]);
    return $count = (int)$row['total'];
}
