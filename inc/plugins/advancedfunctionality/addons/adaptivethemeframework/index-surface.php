<?php
/** Index presentation adapters for MyBB and optional AF providers. */
if (!defined('IN_MYBB')) die('No direct access');

/** Recognise the misplaced ATF card, including pre-popover revisions. */
function af_adaptivethemeframework_is_forum_card_template(string $template): bool
{
    return (bool)preg_match('~^\s*<article class="atf-card atf-forum-card" data-forum-id=~', $template)
        && str_contains($template, '{$lastpost}')
        && str_contains($template, 'atf-forum-card__stats');
}

/** Repair the request-local template cache before MyBB interpolates $lastpost. */
function af_adaptivethemeframework_prepare_index_forumbits(): void
{
    global $templates;
    if (!is_object($templates) || !str_contains($templates->get('index', 0, 0), '<!--atf-index-frame-library-->')) return;

    $lastpost = 'forumbit_depth2_forum_lastpost';
    if (af_adaptivethemeframework_is_forum_card_template($templates->get($lastpost, 0, 0))) {
        $seed = file_get_contents(__DIR__.'/templates/forumbit_depth2_forum_lastpost.html');
        if (is_string($seed) && $seed !== '') $templates->cache[$lastpost] = $seed;
    }

    $card = 'forumbit_depth2_forum';
    $html = $templates->get($card, 0, 0);
    if (af_adaptivethemeframework_is_forum_card_template($html)) {
        // forumdisplay retains the native list. On the index only the chip marker is needed.
        $marker = '<!--atf-subforums:{$forum[\'fid\']}-->';
        $templates->cache[$card] = str_replace(
            [$marker.'{$subforums}<!--/atf-subforums-->', '{$modlist}{$subforums}'],
            [$marker.'<!--/atf-subforums-->', '{$modlist}'.$marker.'<!--/atf-subforums-->'],
            $html
        );
    }
}

/** Give AdvancedStatistic a precise replacement boundary even with template comments disabled. */
function af_adaptivethemeframework_compose_index(): void
{
    global $boardstats;
    if (str_contains((string)$boardstats, '<!-- start: index_boardstats -->')) return;
    if (trim((string)$boardstats) !== '' || (function_exists('af_is_addon_enabled') && af_is_addon_enabled('advancedstatistic'))) {
        $boardstats = '<!-- start: index_boardstats -->'.$boardstats.'<!-- end: index_boardstats -->';
    }
}

function af_adaptivethemeframework_decorate_index(string &$page): void
{
    global $mybb, $lang, $recordcount;
    $marker = '<!--atf-index-frame-library-->';
    if (!str_contains($page, $marker)) return;

    $audience = empty($mybb->user['uid']) ? 'guest' : 'member';
    $header = af_atf_header_settings();
    $page = strtr($page, [
        $marker => af_adaptivethemeframework_frame_library(),
        '<!--atf-index-hero-->' => af_atf_render_header_panel($header, $audience),
        // Customized templates may still use individual R2/R3 decoration markers.
        '<!--atf-index-banner-art-->' => af_atf_header_art($header),
        '<!--atf-index-hero-frame-->' => af_adaptivethemeframework_frame('ornate'),
    ]);

    // Forumbits already reflect MyBB's permissions, sort order and visibility.
    $page = (string)preg_replace_callback(
        '~<!--atf-category-count-->(.*?)<!--atf-category-end-->~s',
        static function (array $match) use ($mybb): string {
            preg_match_all('~<article class="atf-card atf-forum-card" data-forum-id="([1-9][0-9]*)"~', $match[1], $cards);
            $count = count(array_unique($cards[1]));
            if ($count === 0) return $match[1];
            $isRussian = (($mybb->user['language'] ?? '') ?: $mybb->settings['bblanguage']) === 'russian';
            $label = $count === 1 ? 'forum' : 'forums';
            if ($isRussian) {
                $last = $count % 10;
                $label = match (true) {
                    $count % 100 >= 11 && $count % 100 <= 14 => 'форумов',
                    $last === 1 => 'форум',
                    $last >= 2 && $last <= 4 => 'форума',
                    default => 'форумов',
                };
            }
            return '<span class="atf-forum-category__count">'.my_number_format($count).' '.$label.'</span>'.$match[1];
        },
        $page
    );

    $page = (string)preg_replace_callback(
        '~<!--atf-subforums:([1-9][0-9]*)-->.*?<!--/atf-subforums-->~s',
        static fn(array $match): string => af_adaptivethemeframework_index_subforums((int)$match[1]),
        $page
    );

    $decorations = [
        '<!--atf-index-category-frame-->' => af_adaptivethemeframework_frame('category'),
        '<!--atf-index-pun-frame-->' => af_adaptivethemeframework_frame('pun'),
        '<!--atf-index-statistics-frame-->' => af_adaptivethemeframework_frame('statistics'),
        '<!--atf-index-card-frame-->' => af_adaptivethemeframework_frame('card'),
        '<!--atf-index-forum-icon-->' => af_adaptivethemeframework_frame('icon').af_adaptivethemeframework_frame_icon('star'),
        '<!--atf-index-thread-icon-->' => af_adaptivethemeframework_frame_icon('chat'),
        '<!--atf-index-post-icon-->' => af_adaptivethemeframework_frame_icon('file'),
        '<!--atf-index-lastpost-separator-->' => af_adaptivethemeframework_frame('separator'),
    ];
    $page = af_atf_forum_images_apply(strtr($page, $decorations));

    $rail = '<div class="af-am-rail">';
    $scroll = '<div class="af-am-rail-scroll">';
    if (str_contains($page, $rail.$scroll)) {
        $mobileHead = '<div class="atf-index__mobile-head"><button type="button" hidden class="atf-index__menu-toggle"'
            .' aria-controls="atf-index-menu" aria-expanded="false" aria-label="Меню"><span aria-hidden="true">☰</span></button>'
            .'<a href="'.htmlspecialchars_uni($mybb->settings['bburl'].'/index.php').'">WARP</a></div>';
        $page = str_replace($rail.$scroll, $rail.af_adaptivethemeframework_frame('navigation')
            .'<div class="af-am-rail-scroll" id="atf-index-menu">'.$mobileHead, $page);
    }

    // The provider owns the statistics and their visibility. Add ornaments to
    // its server-rendered components after AF has applied the optional addon.
    $statistics = '<div class="af_as_section" data-af-as="1">';
    if (str_contains($page, $statistics)) {
        $compact = af_adaptivethemeframework_frame('compact');
        $separator = af_adaptivethemeframework_frame('separator');
        $panel = af_adaptivethemeframework_frame('card');
        $page = strtr($page, [
            '<div class="af_as_col af_as_left">' => '<div class="af_as_col af_as_left">'.$panel,
            '<div class="af_as_panel">' => '<div class="af_as_panel">'.$panel,
            '<div class="af_as_panel af_as_panel_today">' => '<div class="af_as_panel af_as_panel_today">'.$panel,
            '<div class="af_as_panel_title">' => '<div class="af_as_panel_title">'.$separator,
            '<div class="af_as_online_grid">' => '<div class="af_as_online_grid" tabindex="0" role="group" aria-label="'
                .htmlspecialchars_uni((string)($lang->af_advancedstatistic_online_now ?? 'Online now')).'">',
        ]);
        $page = (string)preg_replace_callback(
            '~<div class="af_as_stat" data-af-as-icon="(chat|file|pen|user|cup)">~',
            static fn(array $match): string => $match[0].$compact.af_adaptivethemeframework_frame_icon($match[1]),
            $page
        );
        $page = (string)preg_replace_callback(
            '~<div class="af_as_recent_item"[^>]*>~',
            static fn(array $match): string => $match[0].$separator,
            $page
        );
        if (isset($recordcount, $lang->stats_mostonline)) {
            // MyBB supplies the all-time record. Today's visitor count is a separate metric.
            $record = '<div class="atf-index__record">'.$separator
                .af_adaptivethemeframework_frame_icon('chart').htmlspecialchars_uni(strip_tags($lang->stats_mostonline)).'</div>';
            $today = '<div class="af_as_panel af_as_panel_today">'.$panel;
            $page = str_replace($today, $today.$record, $page);
        }
    }
}


/** Use the same active forum tree and effective permissions that MyBB used for the index. */
function af_adaptivethemeframework_index_subforums(int $fid): string
{
    global $fcache, $forumpermissions, $mybb;
    if (empty($fcache[$fid])) return '';

    $parentPermissions = $forumpermissions[$fid] ?? forum_permissions($fid);
    if ((int)($parentPermissions['canview'] ?? 0) !== 1) return '';

    $icons = function_exists('af_afo_normalize_icon') && af_is_addon_enabled('advancedfontawesome');
    $rows = [];
    foreach ($fcache[$fid] as $siblings) {
        foreach ($siblings as $forum) {
            $child = (int)$forum['fid'];
            $permissions = $forumpermissions[$child] ?? forum_permissions($child);
            if ((int)($permissions['canview'] ?? 0) !== 1 || !forum_password_validated($forum, true, true)) continue;

            $icon = $icons ? af_afo_normalize_icon((string)($forum['af_fa_icon'] ?? '')) : '';
            $rows[] = '<li><a href="'.htmlspecialchars_uni(get_forum_link($child)).'"'.(!$rows ? ' autofocus' : '').'>'
                .($icon !== '' ? '<i class="'.htmlspecialchars_uni($icon).'" aria-hidden="true"></i>' : '')
                .htmlspecialchars_uni((string)$forum['name']).'</a></li>';
        }
    }
    if (!$rows) return '';

    $isRussian = (($mybb->user['language'] ?? '') ?: ($mybb->settings['bblanguage'] ?? '')) === 'russian';
    $label = $isRussian ? 'Подфорумы' : 'Subforums';
    $id = 'atf-subforums-'.$fid;
    return '<button type="button" class="atf-subforums-chip" popovertarget="'.$id.'">'
        .af_adaptivethemeframework_frame_icon('file').$label.' · '.my_number_format(count($rows))
        .'<span class="atf-subforums-chip__arrow" aria-hidden="true"></span></button>'
        .'<div id="'.$id.'" class="atf-subforums-popover" popover="auto" aria-label="'.$label.'"><ul>'
        .implode('', $rows).'</ul></div>';
}
