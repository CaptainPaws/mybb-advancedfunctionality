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
        $html = str_replace(
            [$marker.'{$subforums}<!--/atf-subforums-->', '{$modlist}{$subforums}'],
            [$marker.'<!--/atf-subforums-->', '{$modlist}'.$marker.'<!--/atf-subforums-->'],
            $html
        );
        // Keep the installed template and group the existing heading and
        // description for grid placement on the index only.
        $templates->cache[$card] = (string)preg_replace(
            '~(<div class="atf-forum-card__identity atf-card__identity">\s*)(<h2 class="atf-forum-card__title atf-card__title">.*?)(\s*<div class="atf-forum-card__subforums">)~s',
            '$1<div class="atf-forum-card__summary">$2</div>$3',
            $html,
            1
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
    global $mybb;
    $marker = '<!--atf-index-frame-library-->';
    if (!str_contains($page, $marker)) return;

    $audience = empty($mybb->user['uid']) ? 'guest' : 'member';
    $header = af_atf_index_header_markup($page, $audience);
    if (str_starts_with($header['<!--atf-index-hero-->'] ?? '', '<section class="atf-hero-panel"')) {
        // The published composition owns the homepage slot; leave other pages and the stock header alone.
        $page = (string)preg_replace('~<!--af_fastnews-->.*?<!--/af_fastnews-->~s', '', $page);
    }
    $page = strtr($page, [$marker => af_adaptivethemeframework_frame_library()] + $header);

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
            .'<a href="'.htmlspecialchars_uni($mybb->settings['bburl'].'/index.php').'">'
            .htmlspecialchars_uni((string)(($mybb->settings['bbname'] ?? '') ?: 'WARP')).'</a></div>';
        $page = str_replace($rail.$scroll, $rail.af_adaptivethemeframework_frame('navigation')
            .'<div class="af-am-rail-scroll" id="atf-index-menu">'.$mobileHead, $page);
    }

}

/** Render the provider's prepared values in the WARP index layout. */
function af_atf_render_index_statistics(
    string $title, string $recentTitle, string $recent, string $onlineTitle, string $avatars,
    array $nowCounts, string $todayTitle, string $todayUsers, array $todayCounts, string $cards
): string {
    global $lang, $recordcount;
    $frame = 'af_adaptivethemeframework_frame';
    $separator = $frame('separator');
    $recent = (string)preg_replace(
        '~<div class="af_as_recent_item"[^>]*>~',
        '$0'.$separator,
        $recent
    );
    $record = isset($recordcount, $lang->stats_mostonline)
        ? htmlspecialchars_uni(strip_tags($lang->stats_mostonline)) : '';
    ob_start();
    require __DIR__.'/templates/index-statistics.php';
    return (string)ob_get_clean();
}

function af_atf_index_statistics_chip(array $counts): string
{
    $items = '';
    foreach ($counts as [$label, $count]) {
        $items .= '<span>'.htmlspecialchars_uni($label).': <b>'.my_number_format($count).'</b></span>';
    }
    return '<div class="atf-stat-chip">'.$items.'</div>';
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
