<?php
if (!defined('IN_MYBB')) die('No direct access');

require_once __DIR__.'/storage.php';
require_once __DIR__.'/schema.php';
require_once __DIR__.'/render.php';

function af_advancedrules_init(): void
{
    global $plugins;
    $plugins->add_hook('misc_start', 'af_advancedrules_misc_route', 10);
}

function af_advancedrules_url(string $type): string
{
    global $mybb;
    return rtrim($mybb->settings['bburl'], '/').'/misc.php?action=advancedrules'.($type === 'faq' ? '&document=faq' : '');
}

function af_advancedrules_public_allowed(): bool
{
    global $mybb;
    return !empty($mybb->settings['af_advancedrules_enabled']) && !empty($mybb->usergroup['canview']);
}

function af_advancedrules_misc_route(): void
{
    global $mybb, $templates, $lang, $header, $headerinclude, $footer;
    if ($mybb->get_input('action') !== 'advancedrules') return;
    if (!af_advancedrules_public_allowed()) error_no_permission();

    if (isset($mybb->input['document']) && !is_string($mybb->input['document'])) {
        http_response_code(404);
        error(af_advancedrules_t('missing'));
        return;
    }
    $requested = $mybb->get_input('document');
    $type = $requested === '' ? 'rules' : $requested;
    if (!in_array($type, ['rules', 'faq'], true)) {
        http_response_code(404);
        error(af_advancedrules_t('missing'));
        return;
    }

    try {
        $row = af_advancedrules_read($type);
        if (!$row) throw new DomainException('unavailable');
        $snapshot = af_advancedrules_decode($row['published']);
    } catch (DomainException $e) {
        http_response_code(503);
        error(af_advancedrules_t('unavailable'));
        return;
    }
    if (!$snapshot['enabled']) error_no_permission();

    $title = af_advancedrules_e(af_advancedrules_title($type, $snapshot));
    $lang->rules_title = $title;
    add_breadcrumb($title, af_advancedrules_e(af_advancedrules_url($type)));
    af_front_ensure_header_bits();
    $content = af_advancedrules_render($type, $snapshot, (int)$row['published_at']);
    $template = $templates->get('rules_document');
    if ($template === '') {
        http_response_code(503);
        error(af_advancedrules_t('unavailable'));
        return;
    }
    eval('$page = "'.$template.'";');
    output_page($page);
    exit;
}

function af_advancedrules_pre_output(&$page = ''): void
{
    global $mybb;
    if (!is_string($page) || !af_advancedrules_public_allowed() || str_contains($page, '<!--af_advancedrules_nav-->')) return;
    if (function_exists('af_advancedmenu_pre_output') && !empty($mybb->settings['af_advancedmenu_enabled'])) return;
    $selector = trim($mybb->settings['af_advancedrules_nav_where'] ?? '');
    if ($selector !== '' && strtolower($selector) !== 'ul.menu.top_links') return;

    $page = preg_replace_callback('~(<ul\b[^>]*\bclass=(["\'])(.*?)\2[^>]*>)(.*?)(</ul>)~is',
        static function (array $match) use ($mybb): string {
            static $handled = false;
            $classes = preg_split('/\s+/', $match[3]);
            if ($handled || !in_array('menu', $classes, true) || !in_array('top_links', $classes, true)) return $match[0];
            $handled = true;
            preg_match_all('~\bhref\s*=\s*(["\'])(.*?)\1~is', $match[4], $links);
            foreach ($links[2] as $href) {
                $parts = parse_url(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (!$parts) continue;
                $target = parse_url(af_advancedrules_url('rules'));
                if (isset($parts['host']) && strcasecmp($parts['host'], $target['host']) !== 0) continue;
                if (!in_array($parts['path'] ?? '', ['misc.php', './misc.php', $target['path']], true)) continue;
                parse_str($parts['query'] ?? '', $query);
                if (($query['action'] ?? '') === 'advancedrules' && in_array($query['document'] ?? '', ['', 'rules'], true)) return $match[0];
            }
            $current = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'misc.php'
                && $mybb->get_input('action') === 'advancedrules'
                && in_array($mybb->get_input('document'), ['', 'rules'], true);
            return $match[1].$match[4].'<li class="advancedrules-link"><a href="'.af_advancedrules_e(af_advancedrules_url('rules')).'"'
                .($current ? ' aria-current="page"' : '').'>'
                .af_advancedrules_e(($mybb->settings['af_advancedrules_nav_text'] ?? '') ?: af_advancedrules_t('rules_tab'))
                .'</a></li><!--af_advancedrules_nav-->'.$match[5];
        }, $page) ?? $page;
}
