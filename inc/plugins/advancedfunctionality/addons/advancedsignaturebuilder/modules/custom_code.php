<?php
/** Server-owned compiler for a well-formed, passive HTML fragment and a small CSS grammar. */
if (!defined('IN_MYBB')) die('No direct access');

function af_asb_custom_allowed(): bool
{
    return (string)($GLOBALS['mybb']->settings['af_advancedsignaturebuilder_custom_code']??'0') === '1';
}

function af_asb_custom_error(string $message): never
{
    throw new AF_ASB_FieldException('Пользовательский код: '.$message,'custom_code');
}

function af_asb_validate_custom_source(array $model): void
{
    if (!is_bool($model['custom_enabled'])) af_asb_custom_error('некорректный переключатель.');
    foreach (['custom_html'=>8192,'custom_css'=>4096] as $key=>$limit) {
        $source = $model[$key];
        if (!is_string($source) || strlen($source)>$limit || !mb_check_encoding($source,'UTF-8')
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$source)) {
            af_asb_custom_error('неверная кодировка или превышен лимит '.$limit.' байт для '.$key.'.');
        }
    }
}

function af_asb_custom_styles(string $source): array
{
    // This is a closed grammar, not a filter for general CSS. Only the parsed property and
    // its complete validated value can be emitted, and only on the matching DOM element.
    $space = '[ \t\r\n]*';
    $class = '(sig-user-[a-z][a-z0-9-]{0,31})';
    $offset = $rules = $declarations = 0;
    $styles = [];
    while ($offset<strlen($source)) {
        if (preg_match('/\G'.$space.'\z/',$source,$match,0,$offset)) break;
        if (!preg_match('/\G'.$space.'\.(?:'.$class.')'.$space.'\{([^{}]*)\}/',$source,$match,0,$offset)) {
            af_asb_custom_error('ожидается один селектор .sig-user-имя и блок деклараций.');
        }
        if (++$rules>32) af_asb_custom_error('более 32 CSS-правил.');
        $offset += strlen($match[0]);
        $selector = $match[1];
        foreach (explode(';',trim(trim($match[2]),';')) as $declaration) {
            if ($declaration === '') continue;
            if (++$declarations>128) af_asb_custom_error('более 128 CSS-деклараций.');
            if (!preg_match('/\A'.$space.'([a-z-]+)'.$space.':([^:]+)\z/',$declaration,$parts)) {
                af_asb_custom_error('некорректная CSS-декларация.');
            }
            $property = $parts[1];
            $value = trim($parts[2]," \t\r\n");
            $styles[$selector][$property] = af_asb_custom_css_value($property,$value);
        }
    }
    return $styles;
}

function af_asb_custom_css_value(string $property,string $value): string
{
    $grammar = match ($property) {
        'text-align' => 'left|center|right|start|end',
        'font-weight' => 'normal|bold|[1-9]00',
        'font-style' => 'normal|italic',
        'text-decoration' => 'none|underline|line-through',
        'font-size' => '(?:0\.(?:7[5-9]|[89][0-9]?)|1(?:\.[0-4][0-9]?|\.50?)?)rem',
        'line-height' => '[12](?:\.[0-9]{1,2})?',
        'color', 'border-color' => 'currentColor|#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|accent',
        'margin-block','padding','gap','border-radius' => '0|(?:0\.[0-9]{1,2}|1(?:\.[0-9]{1,2})?|2)rem',
        'border-width' => '0|[1-3]px',
        'border-style' => 'none|solid|dashed|dotted',
        'display' => 'block|inline|inline-block|flex',
        'flex-direction' => 'row|column',
        'justify-content' => 'start|center|end|space-between',
        'align-items' => 'start|center|end|stretch',
        default => null,
    };
    if ($grammar===null) af_asb_custom_error('свойство CSS «'.$property.'» не разрешено.');
    if (!preg_match('/\A(?:'.$grammar.')\z/',$value)) af_asb_custom_error('недопустимое значение свойства «'.$property.'».');
    if ($value==='accent') return 'var(--atf-post-accent,currentColor)';
    if ($property==='padding' && $value!=='0') return 'min('.$value.', 5%)';
    return $value;
}

function af_asb_custom_for_model(array $model): array
{
    $empty = ['html'=>'','bbcode'=>''];
    if (!af_asb_custom_allowed() || empty($model['custom_enabled'])) return $empty;

    $allowLinks = !empty($GLOBALS['mybb']->settings['sigmycode']);
    $fragment = af_asb_custom_fragment($model['custom_html'],$model['custom_css'],$allowLinks);
    $text = (string)($model['text']??'');
    if (($model['text_format']??'plain')==='bbcode') $text = html_entity_decode($text,ENT_QUOTES|ENT_HTML5,'UTF-8');
    if (mb_strlen($text)+$fragment['length']>af_asb_limits()['text']) {
        af_asb_custom_error('основной текст и HTML вместе превышают лимит текста подписи.');
    }
    if (trim($fragment['bbcode'])==='' && $fragment['html']!=='') {
        af_asb_custom_error('добавьте текст, который можно перенести в нативную подпись.');
    }
    if (count($model['buttons']??[])+$fragment['links']>6) af_asb_custom_error('допустимо до шести ссылок вместе с кнопками.');
    return $fragment;
}

function af_asb_custom_fragment(string $html,string $css,bool $mycode): array
{
    // Keep only a bounded request-local cache. Persisted sources are parsed under the current policy.
    static $cache = [];
    $key = ($mycode?'1':'0').strlen($html).':'.$html.$css;
    if (isset($cache[$key])) return $cache[$key];
    $styles = af_asb_custom_styles($css);
    $state = ['elements'=>0,'links'=>0,'length'=>0,'styles'=>$styles,'mycode'=>$mycode];
    $output = ['html'=>'','bbcode'=>''];
    if (trim($html)!=='') {
        if (!class_exists('DOMDocument')) af_asb_custom_error('на сервере требуется расширение PHP DOM.');
        if (str_contains($html,'<!') || str_contains($html,'<?')) af_asb_custom_error('декларации, комментарии и инструкции XML запрещены.');
        $dom = new DOMDocument('1.0','UTF-8');
        $xml = '<?xml version="1.0" encoding="UTF-8"?><asb-root>'.$html.'</asb-root>';
        if (!@$dom->loadXML($xml,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)
            || $dom->documentElement?->nodeName!=='asb-root') {
            af_asb_custom_error('нужен корректно вложенный HTML: закройте парные теги, используйте <br /> и экранируйте &.');
        }
        $output = af_asb_custom_children($dom->documentElement,$state,1,'asb-root');
    }
    $result = $output+['links'=>$state['links'],'length'=>$state['length']];
    if (count($cache)<64) $cache[$key] = $result;
    return $result;
}

function af_asb_custom_children(DOMElement $parent,array &$state,int $depth,string $parentTag): array
{
    $out = ['html'=>'','bbcode'=>''];
    foreach ($parent->childNodes as $node) {
        if ($node instanceof DOMText && $node->nodeType===XML_TEXT_NODE) {
            if (in_array($parentTag,['ul','ol'],true)) {
                if (trim($node->data)!=='') af_asb_custom_error('внутри списка допустимы только элементы li.');
                continue;
            }
            $value = preg_replace('/[ \t\r\n]+/',' ',$node->data);
            $state['length'] += mb_strlen($value);
            $text = function_exists('bad_word_filter') ? bad_word_filter($value) : $value;
            $out['html'] .= af_asb_custom_escape($text);
            $out['bbcode'] .= af_asb_editor_plain($value);
        } elseif ($node instanceof DOMElement) {
            $child = af_asb_custom_element($node,$state,$depth,$parentTag);
            $out['html'] .= $child['html'];
            $out['bbcode'] .= $child['bbcode'];
        } else {
            af_asb_custom_error('недопустимый узел HTML.');
        }
    }
    return $out;
}

function af_asb_custom_escape(string $value): string
{
    return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}

function af_asb_custom_element(DOMElement $node,array &$state,int $depth,string $parentTag): array
{
    $inline = ['span','strong','em','b','i','u','s','br','a'];
    $blocks = ['div','p','blockquote','ul','ol','li'];
    $tag = $node->tagName;
    if ((!in_array($tag,$inline,true) && !in_array($tag,$blocks,true)) || $node->namespaceURI!==null) {
        af_asb_custom_error('недопустимый тег «'.$tag.'».');
    }
    if (++$state['elements']>64 || $depth>8) af_asb_custom_error('допустимо до 64 элементов и 8 уровней вложенности.');
    $inList = in_array($parentTag,['ul','ol'],true);
    if (($tag==='li')!==$inList || $parentTag==='br' || $parentTag==='a'
        || (in_array($parentTag,array_merge($inline,['p']),true) && in_array($tag,$blocks,true))) {
        af_asb_custom_error('тег «'.$tag.'» в этом месте не разрешён.');
    }

    $classes = $node->getAttribute('class');
    $href = $node->getAttribute('href');
    foreach ($node->attributes as $attribute) {
        if ($attribute->namespaceURI!==null || ($attribute->nodeName!=='class' && !($tag==='a' && $attribute->nodeName==='href'))) {
            af_asb_custom_error('недопустимый атрибут «'.$attribute->nodeName.'».');
        }
    }
    // Namespace declarations are not ordinary DOM attributes.
    if ($node->lookupNamespaceURI(null)!==null) af_asb_custom_error('пространства имён HTML запрещены.');

    $classes = preg_split('/[ \t\r\n]+/',trim($classes),-1,PREG_SPLIT_NO_EMPTY);
    if (count($classes)>4) af_asb_custom_error('допустимо до четырёх классов элемента.');
    $declarations = [];
    foreach ($classes as $class) {
        if (!preg_match('/\Asig-user-[a-z][a-z0-9-]{0,31}\z/',$class)) af_asb_custom_error('класс должен начинаться с sig-user-.');
        $declarations = array_replace($declarations,$state['styles'][$class]??[]);
    }
    $attributeHtml = $classes ? ' class="'.implode(' ',$classes).'"' : '';
    if ($declarations) {
        $styles = [];
        foreach ($declarations as $property=>$value) $styles[] = $property.':'.$value;
        $attributeHtml .= ' style="'.af_asb_custom_escape(implode(';',$styles)).'"';
    }
    if ($tag==='br') {
        if ($node->hasChildNodes()) af_asb_custom_error('тег br должен быть пустым.');
        return ['html'=>'<br'.$attributeHtml.'>','bbcode'=>"\n"];
    }
    if ($tag==='a') {
        if (!$state['mycode'] || !af_asb_url($href) || preg_match('/[\p{C}\p{Z}]/u',$href)
            || trim($node->textContent)==='') {
            af_asb_custom_error('нужна непустая HTTP(S)-ссылка, разрешённая настройками MyBB.');
        }
        if (++$state['links']>6) af_asb_custom_error('допустимо до шести ссылок.');
        $attributeHtml .= ' href="'.af_asb_custom_escape($href).'" rel="ugc noopener nofollow"';
    }
    $child = af_asb_custom_children($node,$state,$depth+1,$tag);
    $native = $child['bbcode'];
    $bbtag = ['strong'=>'b','em'=>'i','b'=>'b','i'=>'i','u'=>'u','s'=>'s','blockquote'=>'quote'][$tag]??null;
    if ($state['mycode'] && $bbtag!==null && trim($native)!=='') $native = '['.$bbtag.']'.$native.'[/'.$bbtag.']';
    if ($tag==='a') $native = '[url='.$href.']'.trim($native).'[/url]';
    if ($tag==='li') $native = ($state['mycode']?'[*]':'• ').trim($native)."\n";
    if ($state['mycode'] && in_array($tag,['ul','ol'],true)) $native = '[list'.($tag==='ol'?'=1':'')."]\n".$native.'[/list]';
    if (in_array($tag,$blocks,true) && $tag!=='li') $native = "\n".trim($native)."\n";
    return ['html'=>'<'.$tag.$attributeHtml.'>'.$child['html'].'</'.$tag.'>','bbcode'=>$native];
}
