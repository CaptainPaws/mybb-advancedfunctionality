<?php
if (!defined('IN_MYBB')) die('No direct access');

require_once __DIR__.'/header-panel.php';
require_once __DIR__.'/header-diagnostics.php';

function af_fastnews_panel_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function af_fastnews_panel_text(string $value): string
{
    $safe = af_fastnews_panel_escape($value);
    return nl2br((string)preg_replace_callback('~\[(b|i|u)\]([^\[\]]*)\[/\1\]~i', static function (array $match): string {
        $tag = ['b'=>'strong', 'i'=>'em', 'u'=>'u'][strtolower($match[1])];
        return '<'.$tag.'>'.$match[2].'</'.$tag.'>';
    }, $safe), false);
}

/** Return a recognised local forum route, or an ordinary non-forum URL. */
function af_fastnews_panel_target(string $url): array
{
    global $mybb;
    if (ctype_digit($url) && (int)$url > 0) return ['post',(int)$url];
    $url = af_forum_header_url($url) ?? '';
    if ($url === '') return [];
    $parts = parse_url($url);
    if (!$parts) return [];
    $host = parse_url((string)$mybb->settings['bburl'], PHP_URL_HOST);
    if (isset($parts['host']) && strcasecmp((string)$parts['host'], (string)$host) !== 0) return [];
    $path = basename($parts['path'] ?? '');
    parse_str($parts['query'] ?? '', $query);
    if (($path === 'showthread.php' || preg_match('/^thread-[0-9]+(?:-[a-z0-9-]+)?\.html$/iD', $path))
        && preg_match('/^pid([1-9][0-9]*)$/D', $parts['fragment'] ?? '', $post)) return ['post',(int)$post[1]];
    if ($path === 'showthread.php') {
        foreach (['pid'=>'post','tid'=>'thread'] as $key => $kind) {
            if (isset($query[$key]) && is_string($query[$key]) && ctype_digit($query[$key])) return [$kind,(int)$query[$key]];
        }
        return ['thread',0];
    }
    if ($path === 'forumdisplay.php') {
        return ['forum',isset($query['fid']) && is_string($query['fid']) && ctype_digit($query['fid']) ? (int)$query['fid'] : 0];
    }
    return preg_match('/^(post|thread|forum)-([0-9]+)(?:-[a-z0-9-]+)?\.html$/iD', $path, $match)
        ? [strtolower($match[1]),(int)$match[2]] : [];
}

/** Only published, viewable content can be projected outside its forum. */
function af_fastnews_panel_can_view(int $fid, ?int $owner = null, bool $guestPreview = false): bool
{
    global $mybb;
    $forum = get_forum($fid);
    if (!$forum) return false;
    $parents = array_unique(array_merge([$fid], array_map('intval', explode(',', (string)$forum['parentlist']))));
    foreach ($parents as $parent) {
        $row = get_forum($parent);
        $permissions = forum_permissions($parent);
        if (!$row || empty($row['active']) || empty($permissions['canview']) || !forum_password_validated($row, true)) return false;
        if ($owner !== null && (empty($permissions['canviewthreads'])
            || (!empty($permissions['canonlyviewownthreads']) && (!$owner || $owner !== (int)$mybb->user['uid'])))) return false;
        if ($guestPreview) {
            $guest = forum_permissions($parent, 0, 1);
            if ((string)($row['password'] ?? '') !== '' || empty($guest['canview']) || ($owner !== null
                && (empty($guest['canviewthreads']) || !empty($guest['canonlyviewownthreads'])))) return false;
        }
    }
    return true;
}

/** Resolve all widget references in batches; permissions stay request-local. */
function af_fastnews_panel_data(array $blocks, array $news, array $links, bool $guestPreview = false): array
{
    global $db;
    $ids = ['post'=>[], 'thread'=>[], 'user'=>[]];
    $targets = [];
    foreach ($links as $link) $targets[] = $link['url'];
    foreach ($news as $entry) $targets[] = $entry['params']['url'];
    foreach ($blocks as $block) {
        if (isset($block['params']['url'])) $targets[] = $block['params']['url'];
        if ($block['type'] === 'post') $targets[] = $block['params']['source'];
        if ($block['type'] === 'staff') {
            foreach (array_slice(preg_split('/\R/', $block['params']['people']) ?: [], 0, 12) as $line) {
                if (preg_match('/^\s*([1-9][0-9]*)\s*(?:\||$)/', $line, $match)) $ids['user'][(int)$match[1]] = (int)$match[1];
            }
        }
    }
    foreach ($targets as $url) {
        [$kind,$id] = af_fastnews_panel_target($url) + ['',0];
        if ($id && isset($ids[$kind])) $ids[$kind][$id] = $id;
    }
    $data = ['post'=>[], 'thread'=>[], 'user'=>[], 'guest_preview'=>$guestPreview];
    $data['post'] = af_fastnews_panel_posts($ids['post'], $guestPreview);
    if ($ids['thread']) {
        $query = $db->query("SELECT tid,fid,uid FROM ".TABLE_PREFIX."threads WHERE visible=1 AND closed NOT LIKE 'moved|%' AND tid IN (".implode(',', $ids['thread']).')', 1);
        if (!$query) throw new RuntimeException(af_fastnews_lang('hdr_threads_unavailable'));
        while ($row = $db->fetch_array($query)) {
            if (af_fastnews_panel_can_view((int)$row['fid'], (int)$row['uid'], $guestPreview)) $data['thread'][(int)$row['tid']] = true;
        }
    }
    if ($ids['user']) {
        $query = $db->query('SELECT uid,username,avatar FROM '.TABLE_PREFIX.'users WHERE uid IN ('.implode(',', $ids['user']).')', 1);
        if (!$query) throw new RuntimeException(af_fastnews_lang('hdr_users_unavailable'));
        while ($row = $db->fetch_array($query)) $data['user'][(int)$row['uid']] = $row;
    }
    return $data;
}

/** Request-local batch shared by composition and the ACP post inspector. */
function af_fastnews_panel_posts(array $ids, bool $guestPreview): array
{
    global $db;
    if (!$ids) return [];
    $query = $db->query('SELECT p.pid,p.tid,p.uid,p.username,p.message,p.dateline,t.fid,t.uid AS owner,t.subject,u.avatar,u.uid AS profile_uid
        FROM '.TABLE_PREFIX.'posts p JOIN '.TABLE_PREFIX.'threads t ON t.tid=p.tid AND t.fid=p.fid
        LEFT JOIN '.TABLE_PREFIX.'users u ON u.uid=p.uid
        WHERE p.visible=1 AND t.visible=1 AND t.closed NOT LIKE \'moved|%\' AND p.pid IN ('.implode(',', $ids).')', 1);
    if (!$query) throw new RuntimeException(af_fastnews_lang('hdr_posts_unavailable'));
    $posts = [];
    while ($row = $db->fetch_array($query)) {
        if (af_fastnews_panel_can_view((int)$row['fid'], (int)$row['owner'], $guestPreview)) $posts[(int)$row['pid']] = $row;
    }
    return $posts;
}

function af_fastnews_panel_url(string $url, array $data): string
{
    $url = af_forum_header_url($url) ?? '';
    $target = af_fastnews_panel_target($url);
    if (!$target) return $url;
    [$kind,$id] = $target;
    if ($kind === 'forum') return $id && af_fastnews_panel_can_view($id, null, !empty($data['guest_preview'])) ? $url : '';
    return isset($data[$kind][$id]) ? $url : '';
}

function af_fastnews_panel_absolute(string $url): string
{
    global $mybb;
    if (preg_match('~^(?:https?://|/|#)~i', $url)) return $url;
    return rtrim((string)$mybb->settings['bburl'], '/').'/'.$url;
}

function af_fastnews_panel_icon(string $icon): string
{
    if ($icon === '') return '';
    return '<i class="'.af_fastnews_panel_escape(str_contains($icon, ' ') ? $icon : 'fa-solid '.$icon).'" aria-hidden="true"></i>';
}

function af_fastnews_panel_image(string $url, string $class = ''): string
{
    $url = af_forum_header_url($url) ?? '';
    return $url === '' || str_starts_with($url, '#') ? '' : '<img class="'.$class.'" src="'
        .af_fastnews_panel_escape(af_fastnews_panel_absolute($url)).'" alt="" loading="lazy">';
}

function af_fastnews_panel_avatar(string $url): string
{
    global $mybb, $theme;
    $default = str_replace('{theme}', (string)($theme['imgdir'] ?? 'images'), (string)($mybb->settings['useravatar'] ?? 'images/default_avatar.png'));
    return af_fastnews_panel_image($url, 'af-fastnews-avatar') ?: af_fastnews_panel_image($default, 'af-fastnews-avatar');
}

function af_fastnews_panel_news_allowed(bool $guestPreview = false): bool
{
    global $mybb;
    $groups = trim((string)($mybb->settings['af_fastnews_visible_for'] ?? ''));
    return af_fastnews_news_enabled() && af_fastnews_panel_group_matches($groups, $guestPreview);
}

/** The existing publisher and the header widget read the same announcement collection. */
function af_fastnews_panel_news(array $entries, array $data, bool $safeLegacy, string $mode = 'compact', bool $preparedPreview = false): string
{
    $preparedPreview = $preparedPreview && defined('IN_ADMINCP');
    if (!$preparedPreview && !af_fastnews_panel_news_allowed(!empty($data['guest_preview']))) return '';
    uasort($entries, static fn(array $a, array $b): int => $b['params']['pinned'] <=> $a['params']['pinned']);
    $raw = $preparedPreview ? '' : af_fastnews_get_raw();
    // Outside the header, retain FastNews' existing administrator-authored markup.
    $legacy = $safeLegacy
        ? af_fastnews_panel_text(trim(strip_tags((string)preg_replace('~\[(url|img|video)(?:=[^\]]*)?\].*?\[/\1\]~is', '', $raw))))
        : af_fastnews_parse_message($raw);
    $html = '';
    foreach ($entries as $entry) {
        if (!$preparedPreview && !af_fastnews_panel_visible($entry, !empty($data['guest_preview']))) continue;
        $p = $entry['params'];
        $url = af_fastnews_panel_url($p['url'], $data);
        if ($p['url'] !== '' && $url === '') continue;
        $title = af_fastnews_panel_escape($entry['title']);
        $image = af_fastnews_panel_image($p['image'], 'af-fastnews-news-image');
        if ($title === '' && $p['text'] === '' && $image === '') continue;
        if ($title === '' && $url !== '') $title = af_fastnews_lang('hdr_more');
        if ($url !== '') $title = '<a href="'.af_fastnews_panel_escape(af_fastnews_panel_absolute($url)).'">'.$title.'</a>';
        $html .= '<article class="af-fastnews-announcement">'
            .($p['pinned'] ? '<small>'.htmlspecialchars_uni(af_fastnews_lang('hdr_pinned')).'</small>' : '')
            .($title !== '' ? '<strong>'.$title.'</strong>' : '')
            .($p['date'] !== '' ? '<time datetime="'.$p['date'].'">'.$p['date'].'</time>' : '')
            .$image.($p['text'] !== '' ? '<p>'.af_fastnews_panel_text($p['text']).'</p>' : '').'</article>';
        if ($mode === 'single') return $html;
    }
    $content = $legacy.$html;
    if (trim($content) === '') return '';
    return $mode === 'compact'
        ? '<div class="af-fastnews-news-list" tabindex="0">'.$content.'</div>' : $content;
}

function af_fastnews_panel_block(array $block, array $header, array $data, string $newsHtml,
    array $links = [], array $buttons = [], bool $legacyLinks = false): string
{
    global $mybb;
    $e = 'af_fastnews_panel_escape';
    $p = $block['params'];
    switch ($block['type']) {
        case 'text':
            if ($p['welcome'] && !$header['show_welcome']) return '';
            $text = $p['welcome'] ? $header['welcome_text'] : $p['text'];
            if ($text === '' && $p['welcome'] && $header['show_welcome_title'] && $header['welcome_title'] !== '') {
                return '<p>'.$e($header['welcome_title']).'</p>';
            }
            return $text === '' ? '' : '<p>'.af_fastnews_panel_text($text).'</p>';
        case 'news':
            return $newsHtml;
        case 'leaderboard':
            require_once __DIR__.'/leaderboard-render.php';
            return af_fastnews_render_leaderboard($block['leaderboard'], !empty($data['guest_preview']));
        case 'links':
            $navigation = af_fastnews_navigation($block, $header);
            if (!$navigation['enabled']) return '';
            $items = '';
            $audience = !empty($data['guest_preview']) || empty($mybb->user['uid']) ? 'guest' : 'member';
            foreach ($navigation['items'] as $link) {
                if (!$link['active'] || !in_array($link['audience'], ['all',$audience], true)) continue;
                $url = af_fastnews_panel_url($link['url'], $data);
                if ($url === '') continue;
                $icon = $link['icon'];
                $attributes = '';
                if (!$legacyLinks) {
                    $style = $link['style'] ?? ($navigation['item_style'] === 'inherit'
                        ? ($links['style'] ?? 'text') : $navigation['item_style']);
                    $effect = $link['effect'] ?? 'inherit';
                    if ($effect === 'inherit') {
                        $recommendation = $style === ($buttons['style'] ?? 'button') ? $buttons : $links;
                        $effect = $recommendation['effect'] ?? 'color';
                    }
                    if ($style === 'icon' && $icon === '') $icon = 'fa-solid fa-link';
                    $attributes = ' data-afn-link="'.$e($style).'" data-afn-effect="'.$e($effect).'"';
                }
                $items .= '<a'.$attributes.' href="'.$e(af_fastnews_panel_absolute($url)).'"'
                    .($link['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : '').'>'
                    .af_fastnews_panel_icon($icon).'<span>'.$e($link['label'])
                    .($link['description'] !== '' ? '<small>'.$e($link['description']).'</small>' : '').'</span></a>';
            }
            if ($items === '') return '';
            if (!isset($block['navigation'])) return '<div class="af-fastnews-links" data-columns="'.$p['columns'].'">'.$items.'</div>';
            return af_fastnews_navigation_markup($navigation, $items);
        case 'staff':
            $items = '';
            foreach (array_slice(preg_split('/\R/', $p['people']) ?: [], 0, 12) as $line) {
                [$id, $name, $role] = array_pad(array_map('trim', explode('|', $line, 3)), 3, '');
                if (!ctype_digit($id) || !isset($data['user'][(int)$id])) continue;
                $user = $data['user'][(int)$id];
                $items .= '<a class="af-fastnews-person" href="'.htmlspecialchars_uni(get_profile_link((int)$id)).'">'
                    .af_fastnews_panel_avatar((string)($user['avatar'] ?? '')).'<span>'.$e($name ?: $user['username'])
                    .($role === '' ? '' : '<small>'.$e($role).'</small>').'</span></a>';
            }
            return $items;
        case 'promo':
        case 'status':
            $url = af_fastnews_panel_url($p['url'], $data);
            if ($p['url'] !== '' && $url === '') return '';
            $image = $block['type'] === 'promo' ? af_fastnews_panel_image($p['image'], $p['fit'] ? 'af-fastnews-promo is-contained' : 'af-fastnews-promo') : '';
            $caption = $p['text'] === '' ? '' : '<span>'.af_fastnews_panel_text($p['text']).'</span>';
            if ($image === '' && $caption === '' && $url === '' && empty($p['date'])) return '';
            if ($caption === '' && $url !== '') $caption = '<span>'.($image === '' ? af_fastnews_lang('hdr_more') : $e($block['title'] ?: af_fastnews_lang('hdr_more'))).'</span>';
            $text = af_fastnews_panel_icon($p['icon'] ?? '').$image.$caption;
            return ($url === '' ? $text : '<a class="af-fastnews-promo-link" href="'.$e(af_fastnews_panel_absolute($url)).'">'.$text.'</a>')
                .(!empty($p['date']) ? '<time datetime="'.$p['date'].'">'.$p['date'].'</time>' : '');
        default:
            return '';
    }
}

/** ATF receives ordered, prepared descriptors. A null result requests the legacy header. */
function af_fastnews_navigation_markup(array $group, string $links): string
{
    $e = 'af_fastnews_panel_escape';
    $mode = $group['mode'];
    $disclosure = in_array($mode, ['menu', 'panel'], true);
    $list = '<div class="af-fastnews-links" data-columns="'.$group['columns'].'"'
        .($mode === 'scroll' ? ' tabindex="0"' : '').'>'.$links.'</div>';
    if ($disclosure) {
        $label = af_fastnews_panel_icon($group['button_icon']).' '.$e($group['button_label'] ?: af_fastnews_lang('nav_open'));
        $button = $mode === 'menu' ? '<button type="button" hidden data-afn-nav-trigger>'.$label.'</button>' : '';
        $list = '<details><summary>'.$label.'</summary>'.$button.'<div data-afn-nav-body>'.$list.'</div></details>';
    }
    return '<div class="af-fastnews-navigation" data-afn-nav-mode="'.$e($mode).'" data-afn-nav-align="'.$e($group['align'])
        .'" data-afn-nav-container="'.$e($group['container']).'" data-afn-nav-direction="'.$e($group['direction']).'"'
        .' style="--afn-nav-width:'.$group['width'].'%;--afn-nav-height:'.$group['height'].'px;--afn-nav-padding:'.$group['padding'].'px">'
        .$list.'</div>';
}

function af_fastnews_header_modules(array $header, ?array $panel, array $links = [], array $buttons = [], bool $guestPreview = false, bool $legacyLinks = false, bool $preview = false): ?array
{
    if ($panel === null) return null;
    if ($legacyLinks) {
        foreach ($header['links'] as $link) {
            if (isset($link['style']) || isset($link['effect'])) {
                $legacyLinks = false;
                break;
            }
        }
    }
    $visible = static fn(array $entry): bool => af_fastnews_panel_visible($entry, $guestPreview);
    $blocks = array_filter($panel['blocks'], $visible);
    $targets = [];
    foreach ($blocks as $block) {
        if ($block['type'] !== 'links') continue;
        $navigation = af_fastnews_navigation($block, $header);
        if ($navigation['enabled']) array_push($targets, ...$navigation['items']);
    }
    $hasNews = in_array('news', array_column($blocks, 'type'), true);
    $entries = $hasNews ? array_filter($panel['news'], $visible) : [];
    $featured = [];
    $dataBlocks = $blocks;
    foreach ($blocks as $id => $block) {
        if ($block['type'] !== 'post') continue;
        $settings = $block['featured'];
        $snapshot = $settings['mode'] === 'rated' ? af_fastnews_featured_snapshot($settings, $guestPreview) : null;
        $pid = $settings['mode'] === 'rated' ? ($snapshot['winner']['pid'] ?? 0) : af_fastnews_featured_pid($block['params']['source']);
        $featured[$id] = ['pid'=>$pid, 'snapshot'=>$snapshot];
        $dataBlocks[$id]['params']['source'] = $pid ? (string)$pid : '';
    }
    $data = af_fastnews_panel_data($dataBlocks, $entries, $targets, $guestPreview);
    $newsByMode = [];
    $out = [];
    foreach ($blocks as $id => $block) {
        try {
            $news = '';
            if ($block['type'] === 'news') {
                $mode = $block['params']['mode'] ?? 'compact';
                $news = $newsByMode[$mode] ??= af_fastnews_panel_news($entries, $data, true, $mode);
            }
            if ($block['type'] === 'post') {
                $reference = $featured[$id];
                $post = $data['post'][$reference['pid']] ?? null;
                $snapshot = $reference['snapshot'];
                if (!$post || ($snapshot && !in_array((int)$post['fid'], $snapshot['forums'], true))
                    || ($preview && !af_fastnews_panel_can_view((int)$post['fid'], (int)$post['owner'], true))) continue;
                $html = af_fastnews_featured_card($block, $post, $snapshot['winner']['score'] ?? null);
            } else {
                $html = af_fastnews_panel_block($block, $header, $data, $news, $links, $buttons, $legacyLinks && !isset($block['navigation']));
            }
        } catch (Throwable $error) {
            if (defined('IN_ADMINCP') && IN_ADMINCP) {
                throw new AF_Fastnews_Header_Block_Error($id, $error);
            }
            af_fastnews_header_diagnostic('render_block', $error, ['block_id'=>$id]);
            continue;
        }
        if ($html === '' && $block['type'] !== 'banner') continue;
        $out[$id] = [
            'legacy_links'=>$legacyLinks && $block['type'] === 'links' && !isset($block['navigation']),
            'navigation_menu'=>($block['navigation']['mode'] ?? '') === 'menu',
            'welcome_title_only'=>$block['type'] === 'text' && $block['params']['welcome'] && $header['welcome_text'] === '',
            'type'=>$block['type'], 'title'=>$block['type'] === 'text' && $block['params']['welcome']
                ? ($header['show_welcome_title'] && $header['welcome_text'] !== '' ? $header['welcome_title'] : '')
                : (($block['navigation']['show_title'] ?? true) ? $block['title'] : ''), 'width'=>$block['width'], 'position'=>$block['position'], 'html'=>$html,
        ];
    }
    return $out;
}
