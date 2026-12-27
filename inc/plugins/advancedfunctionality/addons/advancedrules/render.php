<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_advancedrules_t(string $key): string
{
    global $lang;
    static $strings;
    $strings ??= require __DIR__.'/strings.php';
    $language = explode('/', $lang->language ?? 'english', 2)[0];
    return $strings[$language][$key] ?? $strings['english'][$key] ?? $key;
}

function af_advancedrules_e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function af_advancedrules_title(string $type, array $snapshot): string
{
    return $snapshot['title'] !== '' ? $snapshot['title'] : af_advancedrules_t($type);
}

function af_advancedrules_url_allowed(string $url, bool $image): bool
{
    // DOM has already decoded entities. Forbid characters browsers may discard
    // when recognizing a scheme, and browser-specific backslash URL handling.
    if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return false;
    $scheme = parse_url($url, PHP_URL_SCHEME);
    if ($scheme === false) return false;
    if ($scheme !== null) return in_array(strtolower($scheme), $image ? ['http','https'] : ['http','https','mailto'], true);
    return !preg_match('~^[^/?#]*:~', $url);
}

/** Emit only the parser's supported document markup and safe attributes. */
function af_advancedrules_safe_node(DOMNode $node, bool &$filtered): string
{
    if ($node instanceof DOMText) return af_advancedrules_e($node->data);
    if (!$node instanceof DOMElement) return '';
    $tag = strtolower($node->tagName);
    if (in_array($tag, ['script','style','svg','math','iframe','object','embed','form','template'], true)) {
        $filtered = true;
        return '';
    }

    $inside = '';
    foreach ($node->childNodes as $child) $inside .= af_advancedrules_safe_node($child, $filtered);
    $allowed = ['a','img','span','div','strong','b','i','em','u','s','strike','del','sub','sup',
        'p','br','hr','h2','h3','h4','h5','h6','ul','ol','li','blockquote','cite','code','pre',
        'table','caption','thead','tbody','tfoot','tr','td','th','details','summary'];
    if (!in_array($tag, $allowed, true)) {
        $filtered = true;
        return $inside;
    }
    $attrs = '';
    foreach ($node->attributes as $attr) {
        $name = strtolower($attr->name);
        $value = $attr->value;
        $safe = match ($name) {
            'href' => $tag === 'a' && af_advancedrules_url_allowed($value, false),
            'src' => $tag === 'img' && af_advancedrules_url_allowed($value, true),
            'alt' => $tag === 'img',
            'title' => $tag === 'img' || $tag === 'a',
            'colspan', 'rowspan' => in_array($tag, ['td','th'], true) && preg_match('/^[1-9][0-9]?$/D', $value),
            'start' => $tag === 'ol' && preg_match('/^\d{1,5}$/D', $value),
            'type' => $tag === 'ol' && in_array($value, ['1','a','A','i','I'], true),
            'style' => $tag === 'span' && preg_match('/^\s*(?:color\s*:\s*(?:#[0-9a-f]{3,8}|[a-z]{1,24})|font-size\s*:\s*(?:[0-9]{1,2}(?:px|pt)|(?:x{1,2}-)?(?:small|large)|medium)|font-family\s*:\s*[a-z0-9 ,\'-]{1,80})\s*;?\s*$/iD', $value),
            default => false,
        };
        if ($safe) {
            $attrs .= ' '.$name.'="'.af_advancedrules_e($value).'"';
        } elseif (!in_array($name, ['class','rel','target'], true)) {
            $filtered = true;
        }
    }
    if ($tag === 'img' && !str_contains($attrs, ' src="')) return af_advancedrules_e($node->getAttribute('alt'));
    $html = '<'.$tag.$attrs.($tag === 'img' ? ' loading="lazy" decoding="async"' : '').'>';
    return in_array($tag, ['img','br','hr'], true) ? $html : $html.$inside.'</'.$tag.'>';
}

function af_advancedrules_markup(string $source, ?bool &$filtered = null): string
{
    $filtered = (bool)preg_match('~<\s*/?\s*[a-z!]|\[/?(?:html|video|iframe)\b~i', $source);
    if ($source === '') return '';
    if (!class_exists(DOMDocument::class)) {
        $filtered = true;
        return nl2br(af_advancedrules_e($source));
    }
    if (!class_exists('postParser')) require_once MYBB_ROOT.'inc/class_parser.php';
    static $parser;
    $parser ??= new postParser();
    $parsed = $parser->parse_message($source, [
        'allow_html'=>0, 'allow_mycode'=>1, 'allow_basicmycode'=>1, 'allow_smilies'=>0,
        'allow_imgcode'=>1, 'allow_videocode'=>0, 'allow_list'=>1,
        'allow_color'=>1, 'allow_font'=>1, 'allow_size'=>1, 'filter_badwords'=>1, 'nl2br'=>1,
    ]);
    // MyBB's core editor can leave these optional heading tags in source mode.
    $parsed = preg_replace_callback('~\[h([2-6])\]([^\r\n]*?)\[/h\1\]~i',
        static fn(array $match): string => '<h'.$match[1].'>'.$match[2].'</h'.$match[1].'>', $parsed) ?? $parsed;
    $doc = new DOMDocument();
    if (!$doc->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$parsed.'</body></html>',
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
        $filtered = true;
        return nl2br(af_advancedrules_e($source));
    }
    $output = '';
    $body = $doc->getElementsByTagName('body')->item(0);
    if ($body) foreach ($body->childNodes as $node) $output .= af_advancedrules_safe_node($node, $filtered);
    return $output;
}

function af_advancedrules_atf_attributes(string $component, bool $preview): string
{
    if ($preview || !class_exists(\ATF\Components\VisualContract::class, false)) return '';
    return \ATF\Components\VisualContract::attributes('atf.rules.'.$component);
}

function af_advancedrules_render(string $type, array $snapshot, int $publishedAt = 0, bool $preview = false): string
{
    $faq = $type === 'faq';
    $atfActive = !$preview && af_is_addon_enabled('adaptivethemeframework');
    $frame = static fn(string $role): string => $atfActive && function_exists('af_atf_component_frame')
        ? af_atf_component_frame($role, af_atf_active_visual_family()) : '';
    $atf = static fn(string $component): string => af_advancedrules_atf_attributes($component, !$atfActive);
    $searchIcon = $atfActive && function_exists('af_adaptivethemeframework_frame_icon')
        ? af_adaptivethemeframework_frame_icon('search') : '';
    $categories = af_advancedrules_sorted_groups($snapshot['categories'], 'parent');
    $items = af_advancedrules_sorted_groups($snapshot['items'], 'category');

    $permalink = static function (string $anchor) use ($type, $preview): string {
        return '<a class="ar-permalink" data-ar-permalink href="'
            .($preview ? '' : af_advancedrules_e(af_advancedrules_url($type))).'#'.$anchor.'" aria-label="'
            .af_advancedrules_t('permalink').'">#</a>';
    };

    $section = static function (int $id, array $row, string $number, bool $nested = false) use (
        &$section, $faq, $categories, $items, $frame, $permalink, $atf
    ): array {
        $anchor = ($faq ? 'faq-cat-' : 'rules-cat-').$id;
        $title = af_advancedrules_e(($faq ? '' : $number.'. ').$row['title']);
        $heading = $nested ? 'h3' : 'h2';
        $itemHeading = $nested ? 'h4' : 'h3';
        $children = '';
        $inner = '';
        $position = 0;
        foreach ($categories[$id] ?? [] as $childId => $child) {
            [$nav, $content] = $section($childId, $child, $number.'.'.++$position, true);
            $children .= $nav;
            $inner .= $content;
        }
        foreach ($items[$id] ?? [] as $itemId => $item) {
            $position++;
            $itemAnchor = ($faq ? 'faq-' : 'rule-').$itemId;
            $itemTitle = af_advancedrules_e(($faq ? '' : $number.'.'.$position.'. ').$item['title']);
            $body = '<div class="ar-rich ar-answer" data-ar-text'.($faq ? $atf('answer') : '').'>'.af_advancedrules_markup($item['body']).'</div>';
            $children .= '<li><a href="#'.$itemAnchor.'" data-ar-jump>'.$itemTitle.'</a></li>';
            $inner .= '<article class="ar-item'.($faq ? ' ar-question atf-framed-card' : '').'" id="'.$itemAnchor.'" data-ar-entry tabindex="-1"'.$atf($faq ? 'question' : 'rule').'>'
                .($faq
                    ? $frame('card').'<details data-ar-answer><summary data-ar-text>'.$itemTitle.'</summary>'.$body.'</details>'.$permalink($itemAnchor)
                    : '<header><'.$itemHeading.' data-ar-text>'.$itemTitle.'</'.$itemHeading.'>'.$permalink($itemAnchor).'</header>'.$body)
                .'</article>';
        }
        $nav = '<li><a href="#'.$anchor.'" data-ar-jump>'.$title.'</a>'
            .($children !== '' ? '<ul>'.$children.'</ul>' : '').'</li>';
        $content = '<section class="ar-section'.($nested ? ' ar-subsection' : ' atf-framed-card').'" id="'.$anchor.'" data-ar-entry tabindex="-1"'.$atf('section').'>'
            .($nested ? '' : $frame('card')).'<header><'.$heading.' data-ar-text>'.$title.'</'.$heading.'>'.$permalink($anchor).'</header>'
            .($row['description'] === '' ? '' : '<div class="ar-rich ar-section-description" data-ar-text>'.af_advancedrules_markup($row['description']).'</div>')
            .($faq ? '' : '<span class="ar-legacy-anchor" id="rules-paragraphs-'.$id.'" data-ar-legacy="'.$anchor.'"></span>')
            .$inner.'</section>';
        return [$nav, $content];
    };

    $toc = $document = '';
    $position = 0;
    foreach ($categories[0] ?? [] as $id => $row) {
        [$entry, $block] = $section($id, $row, (string)++$position);
        $toc .= $entry;
        $document .= $block;
    }
    $tocLabel = af_advancedrules_t($faq ? 'faq_toc' : 'toc');
    $searchLabel = af_advancedrules_t($faq ? 'faq_search' : 'search');
    $tabs = '';
    foreach (['rules', 'faq'] as $tab) {
        $active = $tab === $type ? ' aria-current="page"' : '';
        $tabs .= '<a class="atf-button atf-button--secondary" href="'.af_advancedrules_e(af_advancedrules_url($tab)).'"'.$active.'>'
            .af_advancedrules_t($tab.'_tab').'</a>';
    }
    $root = $preview ? 'div' : 'main';
    global $mybb;
    return '<'.$root.' class="'.($preview ? '' : 'pun atf-page-shell atf-page atf-rules ')
        .'ar-document" data-ar-document="'.$type.'" data-ar-count="'.af_advancedrules_e(af_advancedrules_t('count')).'"'
        .$atf('shell').' data-ar-copy="'.af_advancedrules_t('copy').'" data-ar-copied="'.af_advancedrules_t('copied').'">'
        .'<header class="ar-header"'.$atf('header').'><h1>'.af_advancedrules_e(af_advancedrules_title($type, $snapshot)).'</h1>'
        .($snapshot['description'] === '' ? '' : '<div class="ar-rich" data-ar-document-description>'.af_advancedrules_markup($snapshot['description']).'</div>')
        .($preview ? '' : '<nav class="ar-tabs" aria-label="'.af_advancedrules_t('documents').'"'.$atf('navigation').'>'.$tabs.'</nav>')
        .'</header><div class="ar-divider">'.$frame('separator').'</div>'
        .'<div class="ar-layout'.($toc === '' ? ' ar-layout--empty' : '').'">'
        .($toc === '' ? '' : '<aside class="ar-sidebar atf-framed-card"'.$atf('sidebar').'>'.$frame('navigation')
            .'<details class="ar-toc" open><summary>'.$tocLabel.'</summary>'
            .'<nav aria-label="'.$tocLabel.'"><ul>'.$toc.'</ul></nav></details></aside>')
        .'<div class="ar-main">'
        .(($toc === '' && $snapshot['description'] === '') || $preview ? '' : '<div class="ar-search" data-ar-search hidden'.$atf('search').'><label>'.($searchIcon === '' ? '' : '<span class="ar-search-icon">'.$searchIcon.'</span>')
            .'<span class="ar-visually-hidden">'.$searchLabel.'</span><input type="search" autocomplete="off" placeholder="'.$searchLabel.'"></label><button class="atf-button atf-button--secondary" type="button" hidden>'
            .af_advancedrules_t('reset').'</button><output aria-live="polite"></output></div>')
        .'<div class="ar-sections">'.$document.'</div><p class="ar-empty" data-ar-empty'
        .' data-ar-original-empty="'.($document === '' ? '1' : '0').'" data-ar-no-results="'.af_advancedrules_t('no_results').'"'
        .($document !== '' ? ' hidden' : '').$atf('empty').'>'.af_advancedrules_t('empty').'</p>'
        .($publishedAt ? '<p class="ar-updated">'.af_advancedrules_t('updated').' <time datetime="'.gmdate('c', $publishedAt).'">'
            .af_advancedrules_e(strip_tags(my_date($mybb->settings['dateformat'], $publishedAt))).'</time></p>' : '')
        .'</div></div></'.$root.'>';
}
