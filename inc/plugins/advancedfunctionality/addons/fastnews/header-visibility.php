<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_fastnews_header_page_defaults(): array
{
    // An unset optional context preserves the previous absence of a full header.
    return ['index'=>true, 'forum'=>true, 'thread'=>true, 'profile'=>false,
        'knowledgebase'=>false, 'shop'=>false, 'catalogs'=>false, 'search'=>false,
        'rules'=>false, 'inventory'=>false, 'character_sheets'=>false, 'other'=>false];
}

function af_fastnews_header_visibility_overrides(array $input): array
{
    $result = [];
    foreach (af_fastnews_header_page_defaults() as $context => $default) {
        $value = $input[$context] ?? null;
        if ($value === '0' || $value === '1') $result[$context] = $value;
    }
    return $result;
}

function af_fastnews_header_page_visibility(): array
{
    $stored = json_decode((string)($GLOBALS['mybb']->settings['af_fastnews_header_pages'] ?? ''), true);
    return is_array($stored) ? af_fastnews_header_visibility_overrides($stored) : [];
}

/** Resolve the public document, independently of its theme or opening template. */
function af_fastnews_header_page_context(string $page): ?string
{
    global $mybb;
    if (defined('IN_ADMINCP') || af_should_skip_preoutput()
        || !preg_match('~<body\b([^>]*)>~i', $page, $body)
        || stripos($page, '</head>') === false || stripos($page, '</body>') === false
        || preg_match('~\bdata-af-layout\s*=\s*(?:"content-only"|\'content-only\'|content-only(?=\s|$))~i', $body[1])
        || strtoupper((string)$mybb->request_method) === 'POST'
        || $mybb->get_input('modal', MyBB::INPUT_INT) === 1
        || $mybb->get_input('fragment', MyBB::INPUT_INT) === 1
        || $mybb->get_input('af_profile_tab') !== '') return null;

    $action = $mybb->get_input('action');
    $script = defined('THIS_SCRIPT') ? THIS_SCRIPT : '';
    $kb = in_array($mybb->get_input('type'), ['rule', 'rules'], true) ? 'rules' : 'knowledgebase';
    return match ($script) {
        'index.php' => $action === '' ? 'index' : null,
        'forumdisplay.php' => $action === '' ? 'forum' : null,
        'showthread.php' => in_array($action, ['', 'thread', 'linear', 'threaded', 'nextnewest', 'nextoldest', 'newpost', 'lastpost'], true) ? 'thread' : null,
        'member.php' => $action === 'profile' ? 'profile' : null,
        'kb.php' => in_array($action, ['', 'kb', 'view', 'kb_help'], true) ? $kb : null,
        'shop.php' => in_array($action, ['', 'shop', 'category', 'shop_category', 'cart', 'shop_cart'], true) ? 'shop' : null,
        'memberlist.php', 'userlist.php', 'characters.php', 'wanted.php', 'abilities.php' => 'catalogs',
        'inventory.php', 'inventories.php' => in_array($action, ['', 'view', 'inventory', 'inventories'], true) ? 'inventory' : null,
        'charactersheets.php' => 'character_sheets',
        'search.php' => in_array($action, ['', 'results', 'do_search', 'getnew', 'getdaily', 'finduser', 'finduserthreads'], true) ? 'search' : null,
        'rules.php' => 'rules',
        'portal.php', 'calendar.php', 'online.php', 'stats.php' => 'other',
        'misc.php' => match ($action) {
            'rules', 'help' => 'rules',
            'kb', 'kb_help' => $kb,
            'shop', 'shop_category', 'shop_cart' => 'shop',
            'inventory', 'inventories' => 'inventory',
            'charactersheets' => 'character_sheets',
            default => null,
        },
        default => null,
    };
}

function af_fastnews_show_header_on_page(string $page): bool
{
    $context = af_fastnews_header_page_context($page);
    if ($context === null) return false;
    $override = af_fastnews_header_page_visibility()[$context] ?? null;
    return $override === null ? af_fastnews_header_page_defaults()[$context] : $override === '1';
}

function af_fastnews_ensure_header_visibility_setting(): void
{
    af_ensure_setting('af_fastnews', 'af_fastnews_header_pages', af_fastnews_lang('header_pages'),
        af_fastnews_lang('header_pages_hint'), 'text', '{}', 23, true);
}
