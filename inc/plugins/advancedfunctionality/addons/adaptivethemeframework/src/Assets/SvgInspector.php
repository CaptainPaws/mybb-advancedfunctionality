<?php
declare(strict_types=1);

namespace ATF\Assets;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Checks source and derivative. Optionally rewrites local IDs and never grants publication. */
final class SvgInspector
{
    public const MAX_BYTES = 524288;
    private const SVG_NS = 'http://www.w3.org/2000/svg';
    private const ID = '[A-Za-z_][A-Za-z0-9_-]{0,95}';
    private const NUMBER = '[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?';
    private const PAINT_ATTRIBUTES = [
        'fill','fill-opacity','fill-rule','clip-rule','opacity','stroke','stroke-width',
        'stroke-linecap','stroke-linejoin','stroke-miterlimit','stroke-opacity','stroke-dasharray',
        'stroke-dashoffset','vector-effect','stop-color','stop-opacity',
    ];

    /** Discard descriptive metadata before applying the existing strict SVG policy. */
    public static function prepare(string $bytes, array &$removed, ?array &$detail = null): string
    {
        self::envelope($bytes);
        // Strip legacy external declarations as text before any XML parser sees them.
        // A declaration with an internal subset cannot match this grammar.
        $external = <<<'REGEX'
~\A(?:\xEF\xBB\xBF)?(?:<\?xml\s+[^?]*\?>)?(?:\s++|<!--(?:(?!-->).)*+-->)*+\K<!DOCTYPE\s+svg\s+(?:SYSTEM\s+|PUBLIC\s+(?:"[^"<>]*"|'[^'<>]*')\s+)(?:"[^"<>]*"|'[^'<>]*')\s*>~s
REGEX;
        $bytes = preg_replace($external, '', $bytes, 1, $legacyDoctype);
        if ($bytes === null || preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i',$bytes)) {
            throw new DomainException('atf.svg_declaration');
        }
        if ($legacyDoctype) $removed['doctype'] = $legacyDoctype;
        $doc = new \DOMDocument();
        $doc->resolveExternals = false;
        $doc->substituteEntities = false;
        if (!@$doc->loadXML($bytes, LIBXML_NONET | LIBXML_NOBLANKS)) {
            throw new DomainException('atf.svg_document');
        }
        $root = $doc->documentElement;
        if ($doc->doctype || !$root || $root->localName !== 'svg'
            || !in_array($root->namespaceURI, [self::SVG_NS,null], true)) {
            throw new DomainException('atf.svg_document');
        }
        // Legacy unqualified SVG uses the same geometry as the default SVG namespace.
        if ($root->namespaceURI === null) $root->setAttribute('xmlns', self::SVG_NS);
        $xpath = new \DOMXPath($doc);
        if ($xpath->query('//processing-instruction()')->length) throw new DomainException('atf.svg_declaration');
        $xpath->registerNamespace('svg', self::SVG_NS);
        foreach (['title'=>'//svg:title | /svg/title','desc'=>'//svg:desc | /svg/desc','metadata'=>'/svg:svg/svg:metadata | /svg/metadata | //svg:metadata','comment'=>'//comment()'] as $kind=>$path) {
            $nodes = $xpath->query($path);
            if ($nodes->length > 0) $removed[$kind] = $nodes->length;
            foreach ($nodes as $node) $node->parentNode->removeChild($node);
        }
        if (!$root->hasAttribute('viewBox')) {
            $width = self::absoluteLength($root->getAttribute('width'));
            $height = self::absoluteLength($root->getAttribute('height'));
            if ($width !== null && $height !== null && min($width, $height) > 0 && max($width, $height) <= 32768) {
                $root->setAttribute('viewBox', '0 0 '.$width.' '.$height);
            }
        }
        $nodes = $doc->getElementsByTagName('*');
        if ($nodes->length > 1024) throw new DomainException('atf.svg_complexity');
        foreach ($nodes as $node) {
            if ($node->namespaceURI !== self::SVG_NS
                && !($node->namespaceURI === null && $root->namespaceURI === null)) continue;
            foreach (iterator_to_array($node->attributes) as $attr) {
                if (in_array($attr->namespaceURI, ['http://www.inkscape.org/namespaces/inkscape',
                    'http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd'], true)
                    || ($attr->namespaceURI === 'http://www.w3.org/XML/1998/namespace' && $attr->localName === 'space')) {
                    $node->removeAttributeNode($attr);
                    $removed['editor'] = ($removed['editor'] ?? 0) + 1;
                } elseif ($node->localName === 'use' && $attr->namespaceURI === 'http://www.w3.org/1999/xlink'
                    && $attr->localName === 'href') {
                    if (!str_starts_with($attr->value, '#')) {
                        if ($detail !== null) $detail = ['element'=>'use','attribute'=>$attr->nodeName];
                        throw new DomainException('atf.svg_external_reference');
                    }
                    if (!$node->hasAttribute('href')) $node->setAttribute('href', $attr->value);
                    $node->removeAttributeNode($attr);
                }
            }
            if ($node->hasAttribute('id') && in_array($node->localName,
                ['svg','g','path','rect','circle','ellipse','line','polygon','polyline','use','stop'], true)) {
                // Only definition IDs are reference targets in the Studio policy.
                $node->removeAttribute('id');
            }
            if ($node->hasAttribute('style')) self::flattenStyle($node, $detail);
            foreach (['fill','stroke','clip-path','mask','filter'] as $name) {
                $value = $node->getAttribute($name);
                if (preg_match('~^\s*url\(\s*(["\']?)#('.self::ID.')\1\s*\)\s*$~iD', $value, $match)) {
                    $node->setAttribute($name, 'url(#'.$match[2].')');
                }
            }
        }
        foreach ($xpath->query('/*/*[local-name()="namedview" and namespace-uri()="http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd"]') as $node) {
            $node->parentNode->removeChild($node);
            $removed['editor'] = ($removed['editor'] ?? 0) + 1;
        }
        return $doc->saveXML($root);
    }

    private static function envelope(string $bytes): void
    {
        if (strlen($bytes) > self::MAX_BYTES) throw new DomainException('atf.svg_size');
        if (!class_exists(\DOMDocument::class) || !preg_match('//u', $bytes) || str_contains($bytes, "\0")) {
            throw new DomainException('atf.svg_document');
        }
    }

    private static function flattenStyle(\DOMElement $node, ?array &$detail): void
    {
        $style = $node->getAttribute('style');
        if (strlen($style) > 2048) throw new DomainException('atf.svg_complexity');
        foreach (explode(';', $style) as $declaration) {
            if (trim($declaration) === '') continue;
            $fields = array_map('trim', explode(':', $declaration, 2));
            [$name, $value] = $fields + [1=>''];
            if ($node->localName === 'svg' && $name === 'enable-background'
                && preg_match('/^new(?: [0-9. +-]+)?$/D', $value)) continue;
            if (!in_array($name, self::PAINT_ATTRIBUTES, true) || $value === '') {
                if ($detail !== null) $detail = ['element'=>$node->localName,'attribute'=>substr($name,0,64)];
                throw new DomainException('atf.svg_attribute');
            }
            $node->setAttribute($name, $value);
        }
        $node->removeAttribute('style');
    }

    private static function absoluteLength(string $value): ?float
    {
        if (!preg_match('/^('.self::NUMBER.')(px|in|cm|mm|q|pt|pc)?$/iD', $value, $match)) return null;
        return (float)$match[1] * match (strtolower($match[2] ?? '')) {
            'in'=>96, 'cm'=>96/2.54, 'mm'=>96/25.4, 'q'=>96/101.6, 'pt'=>96/72, 'pc'=>16,
            default=>1,
        };
    }

    /** The worker and portable importer reproduce the same verified derivative. */
    public static function derivative(string $original, string $hash, array &$removed,
        array &$detail, float $deadline, string &$stage): array
    {
        require_once dirname(__DIR__, 4).'/svg-sanitize.php';
        $stage = 'normalize';
        self::checkDeadline($deadline);
        $source = self::prepare($original, $removed, $detail);
        $stage = 'inspect_source';
        self::inspect($source, null, $detail);
        $stage = 'sanitize';
        self::checkDeadline($deadline);
        try {
            $clean = af_sanitize_svg($source);
        } catch (DomainException $error) {
            throw new DomainException('atf.svg_sanitize', 0, $error);
        }
        $stage = 'inspect_derivative';
        $result = self::inspect($clean, 'atf-'.substr($hash, 0, 16).'-', $detail);
        self::inspect($result['markup'], null, $detail);
        self::checkDeadline($deadline);
        return $result;
    }

    private static function checkDeadline(float $deadline): void
    {
        if (microtime(true) >= $deadline) throw new DomainException('atf.svg_deadline');
    }

    public static function inspect(string $bytes, ?string $prefix = null, ?array &$detail = null): array
    {
        self::envelope($bytes);
        if (str_contains($bytes, '<!') || str_contains($bytes, '<?')) {
            throw new DomainException('atf.svg_declaration');
        }
        if ($prefix !== null && !preg_match('/^atf-[a-f0-9]{16}-$/D', $prefix)) {
            throw new DomainException('atf.svg_id_prefix');
        }
        $doc = new \DOMDocument();
        $doc->resolveExternals = false;
        $doc->substituteEntities = false;
        if (!@$doc->loadXML($bytes, LIBXML_NONET | LIBXML_NOBLANKS) || $doc->doctype
            || $doc->documentElement->localName !== 'svg') {
            throw new DomainException('atf.svg_document');
        }
        $root = $doc->documentElement;
        $box = preg_split('/[\s,]++/', trim($root->getAttribute('viewBox')));
        if (count($box) !== 4) {
            throw new DomainException('atf.svg_bounds');
        }
        foreach ($box as $n) {
            if (!is_numeric($n) || abs((float)$n) > 32768) {
                throw new DomainException('atf.svg_bounds');
            }
        }
        if ((float)$box[2] <= 0 || (float)$box[3] <= 0) {
            throw new DomainException('atf.svg_bounds');
        }
        $ids = $references = [];
        $shapes = ['path', 'rect', 'circle', 'polygon', 'ellipse', 'line', 'polyline'];
        $paint = ['linearGradient', 'radialGradient'];
        $definitions = array_merge($paint, ['clipPath', 'mask', 'symbol', 'filter']);
        $children = [
            'svg' => array_merge($shapes, ['g', 'defs', 'use']),
            'g' => array_merge($shapes, ['g', 'use', 'defs']),
            'defs' => $definitions,
            'linearGradient' => ['stop'],
            'radialGradient' => ['stop'],
            'clipPath' => $shapes,
            'mask' => $shapes,
            'filter' => ['feColorMatrix'],
            'symbol' => $shapes,
        ];
        $visible = $filters = $applications = $nodes = $paths = $uses = 0;
        $stack = [[$root, 0, false]];
        while ($stack) {
            [$node, $depth, $inDefinition] = array_pop($stack);
            $tag = $node->localName;
            if ($detail !== null) $detail = ['element'=>mb_substr($tag,0,64)];
            $inDefinition = $inDefinition || $tag === 'defs';
            if ($tag === 'use' && (++$uses > 16 || !$node->hasAttribute('href'))) {
                throw new DomainException('atf.svg_use');
            }
            if (++$nodes > 1024 || $depth > 24) throw new DomainException('atf.svg_complexity');
            if ($node->namespaceURI !== self::SVG_NS
                || $node->prefix !== '' && $node->prefix !== null) {
                throw new DomainException('atf.svg_node');
            }
            if ($tag === 'filter' && (++$filters > 4 || !$node->hasAttribute('id')
                || $node->childNodes->length !== 1)) {
                throw new DomainException('atf.svg_filter');
            }
            if ($tag === 'feColorMatrix' && ($node->getAttribute('type') !== 'saturate'
                || !$node->hasAttribute('values'))) {
                throw new DomainException('atf.svg_matrix');
            }
            foreach ($node->attributes as $attr) {
                $gradient = in_array($tag, ['linearGradient', 'radialGradient'], true);
                $value = $attr->value;
                $canPaint = in_array($tag, $shapes, true) || in_array($tag, ['svg','g','use'], true);
                $referenceType = match ($attr->name) {
                    'fill', 'stroke' => $paint,
                    'clip-path' => ['clipPath'],
                    'mask' => ['mask'],
                    'filter' => ['filter'],
                    'href' => ['symbol'],
                    default => [],
                };
                $url = !$inDefinition && count($referenceType)
                    && preg_match('/^url\(#('.self::ID.')\)$/D', $value, $match);
                $allowed = match ($attr->nodeName) {
                    'filter' => $url && in_array($tag, $shapes, true) && ++$applications <= 8,
                    'type' => $tag === 'feColorMatrix' && $value === 'saturate',
                    'values' => $tag === 'feColorMatrix' && preg_match('/^(?:0(?:\.[0-9]{1,4})?|1(?:\.0{1,4})?)$/D', $value),
                    'viewBox' => $depth === 0,
                    'transform' => in_array($tag, [...$shapes, 'g', 'use'], true) && self::transform($value),
                    'gradientTransform' => $gradient && self::transform($value),
                    'version' => $depth === 0 && in_array($value, ['1.0','1.1','2.0','2'], true),
                    'preserveAspectRatio' => in_array($tag, ['svg','symbol'], true)
                        && preg_match('/^(?:defer +)?(?:none|x(?:Min|Mid|Max)Y(?:Min|Mid|Max))(?: +(?:meet|slice))?$/D', $value),
                    'fill','stroke' => $canPaint && (self::color($value) || $url),
                    'opacity','fill-opacity','stroke-opacity' => $canPaint && self::opacity($value),
                    'fill-rule','clip-rule' => $canPaint && in_array($value, ['nonzero','evenodd'], true),
                    'stroke-width','stroke-dashoffset' => $canPaint && self::coordinate($value)
                        && ($attr->name === 'stroke-dashoffset' || (float)$value >= 0),
                    'stroke-linecap' => $canPaint && in_array($value, ['butt','round','square'], true),
                    'stroke-linejoin' => $canPaint && in_array($value, ['miter','round','bevel'], true),
                    'stroke-miterlimit' => $canPaint && is_numeric($value) && (float)$value >= 1 && (float)$value <= 64,
                    'stroke-dasharray' => $canPaint && self::dashArray($value),
                    'vector-effect' => $canPaint && in_array($value, ['none','non-scaling-stroke'], true),
                    'clip-path', 'mask' => $canPaint && $url,
                    'href' => $tag === 'use' && !$inDefinition && preg_match('/^#'.self::ID.'$/D', $value),
                    'x','y','width','height' => in_array($tag, ['svg','rect','use','mask'], true) && self::coordinate($value)
                        && (!in_array($attr->name, ['width','height'], true) || (float)$value >= 0),
                    'points' => in_array($tag, ['polygon','polyline'], true) && strlen($value) <= 16384
                        && preg_match('/^[0-9., +eE\s-]+$/D', $value),
                    'id' => in_array($tag, $definitions, true) && preg_match('/^'.self::ID.'$/D', $value),
                    'gradientUnits' => $gradient && in_array($value, ['objectBoundingBox', 'userSpaceOnUse'], true),
                    'x1','x2','y1','y2' => in_array($tag, ['linearGradient','line'], true) && self::coordinate($value),
                    'rx','ry' => in_array($tag, ['ellipse','rect'], true) && self::coordinate($value) && (float)$value >= 0,
                    'maskUnits','maskContentUnits' => $tag === 'mask' && in_array($value, ['objectBoundingBox','userSpaceOnUse'], true),
                    'clipPathUnits' => $tag === 'clipPath' && in_array($value, ['objectBoundingBox','userSpaceOnUse'], true),
                    'spreadMethod' => $gradient && in_array($value, ['pad','reflect','repeat'], true),
                    'cx', 'cy', 'r' => in_array($tag, ['radialGradient', 'circle','ellipse'], true) && self::coordinate($value),
                    'fx', 'fy' => $tag === 'radialGradient' && self::coordinate($value),
                    'offset' => $tag === 'stop' && self::coordinate($value),
                    'stop-color' => $tag === 'stop' && self::color($value),
                    'stop-opacity' => $tag === 'stop' && self::opacity($value),
                    'd' => $node->nodeName === 'path' && strlen($attr->value) <= 16384
                        && preg_match('/^[Mm][MmZzLlHhVvCcSsQqTtAa0-9., +eE-]+$/D', $attr->value),
                    default => false,
                };
                if (!$allowed || $attr->namespaceURI !== null) {
                    if ($detail !== null) $detail['attribute'] = mb_substr($attr->nodeName,0,64);
                    if ($referenceType && (($attr->name === 'href' && !str_starts_with($value, '#'))
                        || (preg_match('~^url\(~i', $value) && !preg_match('~^url\(\s*["\']?#~i', $value)))) {
                        throw new DomainException('atf.svg_external_reference');
                    }
                    throw new DomainException('atf.svg_attribute');
                }
                if ($attr->name === 'id') {
                    if (isset($ids[$value])) throw new DomainException('atf.svg_duplicate_id');
                    $ids[$value] = $attr;
                } elseif ($attr->name === 'href') {
                    $references[] = [$attr, substr($value, 1), $referenceType];
                } elseif ($url) {
                    $references[] = [$attr, $match[1], $referenceType];
                }
            }
            if ($node->nodeName === 'path') {
                if (!$node->hasAttribute('d') || $node->hasChildNodes()) {
                    throw new DomainException('atf.svg_path');
                }
            }
            if (in_array($tag, $shapes, true)) {
                ++$paths;
                if (!$inDefinition) ++$visible;
            }
            foreach ($node->childNodes as $child) {
                if (count($stack) >= 1024) throw new DomainException('atf.svg_complexity');
                if (!$child instanceof \DOMElement
                    || !in_array($child->localName, $children[$node->localName] ?? [], true)) {
                    if ($detail !== null && $child instanceof \DOMElement) $detail['element'] = mb_substr($child->localName,0,64);
                    throw new DomainException('atf.svg_child');
                }
                $stack[] = [$child, $depth + 1, $inDefinition];
            }
        }
        if (!$paths || (!$visible && !$uses)) {
            throw new DomainException('atf.svg_empty');
        }
        foreach ($references as [$attr, $target, $types]) {
            if (!isset($ids[$target]) || !in_array($ids[$target]->ownerElement->localName, $types, true)
                || !$ids[$target]->ownerElement->hasChildNodes()) {
                throw new DomainException('atf.svg_reference');
            }
            if ($prefix !== null) {
                $fragment = '#'.$prefix.hash('sha256', $target);
                $attr->value = $attr->name === 'href' ? $fragment : 'url('.$fragment.')';
            }
        }
        $result = ['viewBox' => array_map('floatval', $box), 'paths' => $paths, 'nodes' => $nodes,
            'filters' => $filters, 'filterApplications' => $applications];
        if ($prefix !== null) {
            foreach ($ids as $id => $attr) {
                $attr->value = $prefix.hash('sha256', $id);
            }
            $markup = $doc->saveXML($root);
            if (!is_string($markup) || strlen($markup) > 524288) throw new DomainException('atf.svg_output');
            $result['markup'] = $markup;
        }
        if ($detail !== null) $detail = [];
        return $result;
    }

    /** Allocate IDs per instance even when the same immutable derivative is used twice. */
    public static function instance(string $bytes): string
    {
        $result = self::inspect($bytes, 'atf-'.bin2hex(random_bytes(8)).'-');
        self::inspect($result['markup']);
        return $result['markup'];
    }

    private static function transform(string $value): bool
    {
        if (strlen($value) > 512) return false;
        $functions = 'matrix|translate|scale|rotate|skewX|skewY';
        $number = '[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?';
        $item = '(?:'.$functions.')\s*\(\s*'.$number.'(?:(?:\s*,\s*|\s+)'.$number.')*\s*\)';
        if (!preg_match('~^\s*'.$item.'(?:(?:\s*,\s*|\s+)'.$item.')*\s*$~D', $value)) return false;
        preg_match_all('~('.$functions.')\s*\(([^)]+)\)~', $value, $matches, PREG_SET_ORDER);
        if (count($matches) > 8) return false;
        $scale = 1.0;
        foreach ($matches as [,$name,$arguments]) {
            $args = array_map('floatval', preg_split('/[\s,]+/', trim($arguments)));
            $arity = match ($name) {
                'matrix' => [6],
                'skewX', 'skewY' => [1],
                'rotate' => [1,3],
                default => [1,2],
            };
            if (!in_array(count($args), $arity, true) || max(array_map('abs', $args)) > 32768) return false;
            $factor = match ($name) {
                'matrix' => max(hypot($args[0], $args[1]), hypot($args[2], $args[3])),
                'scale' => max(array_map('abs', $args)),
                'skewX', 'skewY' => 1 + abs(tan(deg2rad($args[0]))),
                default => 1,
            };
            $scale *= max(1, $factor);
            if ($scale > 32) return false;
        }
        return true;
    }

    private static function coordinate(string $value): bool
    {
        return strlen($value) <= 32 && preg_match('/^'.self::NUMBER.'(?:%|px|in|cm|mm|q|pt|pc)?$/iD', $value)
            && abs((float)$value) <= 99999 && abs(self::absoluteLength($value) ?? 0.0) <= 99999;
    }

    private static function color(string $value): bool
    {
        // CSS colour keywords have no resource-loading or expression semantics.
        return preg_match('/^(?:[a-z]{1,24}|#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8}))$/iD', $value) === 1;
    }

    private static function opacity(string $value): bool
    {
        return preg_match('/^'.self::NUMBER.'%?$/D', $value) && (float)$value >= 0
            && (float)$value <= (str_ends_with($value, '%') ? 100 : 1);
    }

    private static function dashArray(string $value): bool
    {
        if ($value === 'none') return true;
        if (strlen($value) > 256) return false;
        $items = preg_split('/(?:\s*,\s*|\s+)/', trim($value));
        if (count($items) > 16) return false;
        foreach ($items as $item) {
            if (!self::coordinate($item) || (float)$item < 0) return false;
        }
        return true;
    }
}
