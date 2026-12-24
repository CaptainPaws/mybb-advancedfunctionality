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
        $templates->cache[$card] = af_atf_index_group_forum_card($html);
    }
}

/** Preserve the installed title and description while grouping them for the Index grid. */
function af_atf_index_group_forum_card(string $markup): string
{
    return (string)preg_replace(
        '~(<div class="atf-forum-card__identity atf-card__identity">\s*)(<h2 class="atf-forum-card__title atf-card__title">.*?)(\s*<div class="atf-forum-card__subforums">)~s',
        '$1<div class="atf-forum-card__summary">$2</div>$3',
        $markup,
        1
    );
}

/** Mark only the known ATF template root. Leave the owner markup and actions intact. */
function af_atf_index_mark_forum_card(string $html, bool $preview = false): string
{
    return (string)preg_replace_callback('~^(\s*<article class="atf-card atf-forum-card")(.*?>)~s',
        static function (array $match) use ($preview): string {
            if (str_contains($match[2], 'data-atf-component=')) return $match[0];
            $attributes = \ATF\Components\VisualContract::nativeAttributes(\ATF\Components\VisualContract::FORUM_CARD,$preview);
            return substr($match[0], 0, -1).$attributes.'>';
        }, $html, 1);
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
    $decorateForum = str_contains($page, $marker);

    $audience = empty($mybb->user['uid']) ? 'guest' : 'member';
    if (!str_contains($page, '<!--atf-index-hero-->')
        && !str_contains($page, '<!--atf-index-banner-art-->')
        && !str_contains($page, '<!--atf-index-hero-frame-->')) {
        af_atf_place_public_header($page);
        $header = [];
    } else {
        $revision = null;
        $header = af_atf_index_header_markup($page, $audience, $revision);
        if (function_exists('af_fastnews_trace_public_header') && af_is_addon_enabled('fastnews')) {
            $context = af_fastnews_header_page_context($page);
            $enabled = af_fastnews_show_header_on_page($page);
            $rendered = (bool)array_filter($header);
            af_fastnews_trace_public_header([
                'page_context'=>$context ?? 'excluded',
                'visibility'=>$context === null ? 'excluded' : ($enabled ? 'enabled' : 'disabled'),
                'slot'=>'index',
                'publication'=>$enabled ? ($revision === null ? 'legacy_or_default' : 'revision') : 'unchecked',
                'render'=>$enabled ? ($rendered ? 'inserted' : 'empty') : 'skipped',
                'placement_reason'=>$context === null ? 'route_or_response_excluded'
                    : ($enabled ? ($rendered ? 'placed' : 'empty_composition') : 'visibility_disabled'),
                'revision'=>$revision,
            ]);
        }
        foreach ($header as $markup) {
            if ($markup === '') continue;
            af_atf_attach_shared_header_styles($page);
            $page = af_atf_remove_owned_legacy_news($page, $markup);
        }
    }
    $page = strtr($page, [$marker => ''] + $header);
    if (!$decorateForum) return;

    if (af_atf_visual_api_enabled()) {
        require_once __DIR__.'/src/Components/VisualContract.php';
        $page = \ATF\Components\VisualContract::markNative($page,
            '~<section class="atf-forum-category" data-forum-id="[1-9][0-9]*"[^>]*>~',
            \ATF\Components\VisualContract::CATEGORY);
        $page = \ATF\Components\VisualContract::markNative($page,
            '~<article class="atf-card atf-forum-card" data-forum-id="[1-9][0-9]*"[^>]*>~',
            \ATF\Components\VisualContract::FORUM_CARD);
        $page = \ATF\Components\VisualContract::markNative($page,
            '~<div class="af_as_section atf-statistics"[^>]*>~','atf.index.statistics');
    }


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

    require_once __DIR__.'/src/Runtime/Panel.php';
    $forumRules = \ATF\Runtime\Panel::document()['policies']['forum'] ?? [];
    if ($forumRules) {
        require_once __DIR__.'/src/Families/VisualPolicy.php';
        $targets = \ATF\Families\VisualPolicy::forumTargets();
        $page = preg_replace_callback('~(<(article|section) class="atf-(?:card atf-forum-card|forum-category)" data-forum-id="([1-9][0-9]*)"[^>]*>\s*(?:<header\b[^>]*>\s*)?)<!--atf-index-(?:card|category)-frame-->~',
            static function (array $match) use ($forumRules,$targets): string {
                $target = ($match[2] === 'article' ? 'forum:' : 'category:').$match[3];
                $rule = \ATF\Families\VisualPolicy::forumRule($forumRules,$target,$targets);
                if (!$rule) return $match[0];
                [$decorAttrs,$art] = \ATF\Families\VisualPolicy::forumDecor($rule,[\ATF\Runtime\Panel::class,'forumAsset']);
                $attrs = \ATF\Families\VisualPolicy::forumAttributes($forumRules,$target,$targets).$decorAttrs;
                $tag = preg_replace_callback('~>\s*$~',static fn($tagEnd)=>$attrs.$tagEnd[0],$match[1],1) ?? $match[1];
                if ($match[2] === 'section' && isset($rule['animation'])) {
                    $tag = preg_replace_callback('~^(<section\b[^>]*)(>)~',static fn($node)=>$node[1].$decorAttrs.$node[2],$tag,1) ?? $tag;
                }
                return $tag.$art.(isset($rule['frame']) ? af_atf_component_frame($rule['frame'])
                    : ($match[2] === 'article' ? '<!--atf-index-card-frame-->' : '<!--atf-index-category-frame-->'));
            },$page) ?? $page;
    }
    $decorations = [
        '<!--atf-index-category-frame-->' => af_atf_component_frame('category'),
        '<!--atf-index-pun-frame-->' => af_atf_component_frame('page'),
        '<!--atf-index-statistics-frame-->' => af_atf_component_frame('statistics'),
        '<!--atf-index-card-frame-->' => af_atf_component_frame('forum'),
        '<!--atf-index-forum-icon-->' => af_atf_component_frame('forum-status').af_adaptivethemeframework_frame_icon('star'),
        '<!--atf-index-thread-icon-->' => af_adaptivethemeframework_frame_icon('chat'),
        '<!--atf-index-post-icon-->' => af_adaptivethemeframework_frame_icon('file'),
        '<!--atf-index-lastpost-separator-->' => af_atf_component_frame('separator'),
    ];
    $page = af_atf_forum_images_apply(strtr($page, $decorations));

}

/** Render the provider's prepared values in the WARP index layout. */
function af_atf_render_index_statistics(
    string $title, string $recentTitle, string $recent, string $onlineTitle, string $avatars,
    array $nowCounts, string $todayTitle, string $todayUsers, array $todayCounts, string $cards
): string {
    global $lang, $recordcount;
    $frame = 'af_atf_component_frame';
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
