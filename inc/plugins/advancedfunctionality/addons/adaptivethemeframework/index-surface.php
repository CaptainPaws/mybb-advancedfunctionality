<?php
/** Index presentation adapters for MyBB and optional AF providers. */
if (!defined('IN_MYBB')) die('No direct access');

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

    $assetBase = rtrim((string)$mybb->settings['bburl'], '/')
        .'/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/';
    $banner = '<img class="atf-index__banner-art" src="'.htmlspecialchars_uni($assetBase.'warp-city.svg')
        .'" width="1440" height="300" alt="" fetchpriority="high">';
    $page = str_replace(
        [$marker, '<!--atf-index-banner-art-->'],
        [af_adaptivethemeframework_frame_library(), $banner],
        $page
    );

    // Forumbits already reflect MyBB's permissions, sort order and visibility.
    $page = (string)preg_replace_callback(
        '~<!--atf-category-count-->(.*?)<!--atf-category-end-->~s',
        static function (array $match) use ($mybb): string {
            $count = substr_count($match[1], '<article class="atf-card atf-forum-card"');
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

    $decorations = [
        '<!--atf-index-hero-frame-->' => af_adaptivethemeframework_frame('ornate'),
        '<!--atf-index-category-frame-->' => af_adaptivethemeframework_frame('category'),
        '<!--atf-index-card-frame-->' => af_adaptivethemeframework_frame('standard'),
        '<!--atf-index-forum-icon-->' => af_adaptivethemeframework_frame('icon').af_adaptivethemeframework_frame_icon('star'),
        '<!--atf-index-thread-icon-->' => af_adaptivethemeframework_frame_icon('chat'),
        '<!--atf-index-post-icon-->' => af_adaptivethemeframework_frame_icon('file'),
        '<!--atf-index-lastpost-separator-->' => af_adaptivethemeframework_frame('separator'),
    ];
    $page = strtr($page, $decorations);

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
        $panel = af_adaptivethemeframework_frame('standard');
        $record = '';
        if (isset($recordcount, $lang->stats_mostonline)) {
            $record = '<div class="atf-index__record">'.af_adaptivethemeframework_frame('separator')
                .af_adaptivethemeframework_frame_icon('chart').htmlspecialchars_uni(strip_tags($lang->stats_mostonline)).'</div>';
        }
        $page = strtr($page, [
            $statistics => $statistics.af_adaptivethemeframework_frame('ornate'),
            '<div class="af_as_col af_as_left">' => '<div class="af_as_col af_as_left">'.$panel,
            '<div class="af_as_panel">' => '<div class="af_as_panel">'.$panel,
            '<div class="af_as_panel af_as_panel_today">' => '<div class="af_as_panel af_as_panel_today">'.$panel.$record,
            '<div class="af_as_stat">' => '<div class="af_as_stat">'.af_adaptivethemeframework_frame('compact'),
        ]);
        $icons = ['chat', 'file', 'pen', 'user', 'cup'];
        $statCount = substr_count($page, '<div class="af_as_stat">');
        if ($statCount === 4) unset($icons[2]);
        $icons = array_values($icons);
        $index = 0;
        $page = (string)preg_replace_callback('~<div class="af_as_stat">~', static function (array $match) use (&$index, $icons): string {
            $icon = $icons[$index++] ?? 'file';
            return $match[0].af_adaptivethemeframework_frame_icon($icon);
        }, $page);
    } else {
        $page = (string)preg_replace_callback(
            '~(<section class="atf-index__section atf-index__statistics"[^>]*>)(?=\s*(?:<!--.*?-->\s*)*<table\b)~s',
            static fn(array $match): string => $match[0].af_adaptivethemeframework_frame('ornate'),
            $page,
            1
        );
    }
}
