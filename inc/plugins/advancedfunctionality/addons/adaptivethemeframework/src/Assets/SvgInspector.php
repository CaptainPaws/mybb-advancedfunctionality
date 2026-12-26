<?php
declare(strict_types=1);

namespace ATF\Assets;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Checks source and derivative. Optionally rewrites local IDs and never grants publication. */
final class SvgInspector
{
    /** Discard descriptive metadata before applying the existing strict SVG policy. */
    public static function prepare(string $bytes, array &$removed): string
    {
        if (strlen($bytes) > 524288 || !class_exists(\DOMDocument::class) || !preg_match('//u',$bytes)
            || str_contains($bytes,"\0")) {
            throw new DomainException('atf.svg_envelope');
        }
        // Strip legacy external declarations as text before any XML parser sees them.
        // A declaration with an internal subset cannot match this grammar.
        $external = <<<'REGEX'
~\A(?:\xEF\xBB\xBF)?(?:<\?xml\s+[^?]*\?>)?(?:\s++|<!--(?:(?!-->).)*+-->)*+\K<!DOCTYPE\s+svg\s+(?:SYSTEM\s+|PUBLIC\s+(?:"[^"<>]*"|'[^'<>]*')\s+)(?:"[^"<>]*"|'[^'<>]*')\s*>~s
REGEX;
        $bytes = preg_replace($external, '', $bytes, 1, $legacyDoctype);
        if ($bytes === null || preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i',$bytes)) {
            throw new DomainException('atf.svg_envelope');
        }
        if ($legacyDoctype) $removed['doctype'] = $legacyDoctype;
        $doc = new \DOMDocument();
        $doc->resolveExternals = false;
        $doc->substituteEntities = false;
        if (!@$doc->loadXML($bytes,LIBXML_NONET | LIBXML_NOBLANKS) || $doc->doctype
            || $doc->getElementsByTagNameNS('http://www.w3.org/2000/svg','svg')->length < 1
            || $doc->documentElement->localName !== 'svg' || $doc->documentElement->namespaceURI !== 'http://www.w3.org/2000/svg') {
            throw new DomainException('atf.svg_document');
        }
        $xpath = new \DOMXPath($doc);
        if ($xpath->query('//processing-instruction()')->length) throw new DomainException('atf.svg_envelope');
        $xpath->registerNamespace('svg','http://www.w3.org/2000/svg');
        foreach (['title'=>'/svg:svg/svg:title','desc'=>'/svg:svg/svg:desc','metadata'=>'/svg:svg/svg:metadata','comment'=>'//comment()'] as $kind=>$path) {
            $nodes = $xpath->query($path);
            if ($nodes->length > 0) $removed[$kind] = $nodes->length;
            foreach ($nodes as $node) $node->parentNode->removeChild($node);
        }
        return $doc->saveXML($doc->documentElement);
    }

    public static function inspect(string $bytes, ?string $prefix = null, ?array &$detail = null): array
    {
        if (!class_exists(\DOMDocument::class) || strlen($bytes) > 524288
            || !preg_match('//u', $bytes) || str_contains($bytes, "\0")
            || str_contains($bytes, '<!') || str_contains($bytes, '<?')) {
            throw new DomainException('atf.svg_envelope');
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
        $box = preg_split('/[ ,]+/', trim($root->getAttribute('viewBox')));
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
        $idPattern = '[A-Za-z_][A-Za-z0-9_-]{0,95}';
        $shapes = ['path', 'rect', 'circle', 'polygon'];
        $paint = ['linearGradient', 'radialGradient'];
        $definitions = array_merge($paint, ['clipPath', 'mask', 'symbol', 'filter']);
        $children = [
            'svg' => array_merge($shapes, ['g', 'defs', 'use']),
            'g' => array_merge($shapes, ['g', 'use']),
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
            if (++$nodes > 1024 || $depth > 24 || $node->namespaceURI !== 'http://www.w3.org/2000/svg'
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
                $referenceType = match ($attr->name) {
                    'fill' => $paint,
                    'clip-path' => ['clipPath'],
                    'mask' => ['mask'],
                    'filter' => ['filter'],
                    'href' => ['symbol'],
                    default => [],
                };
                $url = !$inDefinition && count($referenceType)
                    && preg_match('/^url\(#('.$idPattern.')\)$/D', $value, $match);
                $allowed = match ($attr->nodeName) {
                    'filter' => $url && in_array($tag, $shapes, true) && ++$applications <= 8,
                    'type' => $tag === 'feColorMatrix' && $value === 'saturate',
                    'values' => $tag === 'feColorMatrix' && preg_match('/^(?:0(?:\.[0-9]{1,4})?|1(?:\.0{1,4})?)$/D', $value),
                    'viewBox' => $depth === 0,
                    'transform' => in_array($tag, [...$shapes, 'g', 'use'], true) && self::transform($value),
                    'gradientTransform' => $gradient && self::transform($value),
                    'fill' => in_array($tag, array_merge($shapes, ['g', 'use']), true)
                        && (preg_match('/^(none|#[0-9a-f]{6})$/iD', $value)
                            || $url),
                    'clip-path', 'mask' => in_array($tag, array_merge($shapes, ['g', 'use']), true) && $url,
                    'href' => $tag === 'use' && !$inDefinition && preg_match('/^#'.$idPattern.'$/D', $value),
                    'x', 'y', 'width', 'height' => in_array($tag, ['rect', 'use'], true) && self::coordinate($value),
                    'points' => $tag === 'polygon' && strlen($value) <= 16384 && preg_match('/^[0-9., +eE-]+$/D', $value),
                    'id' => in_array($tag, $definitions, true) && preg_match('/^'.$idPattern.'$/D', $value),
                    'gradientUnits' => $gradient && in_array($value, ['objectBoundingBox', 'userSpaceOnUse'], true),
                    'x1', 'x2', 'y1', 'y2' => $tag === 'linearGradient' && self::coordinate($value),
                    'cx', 'cy', 'r' => in_array($tag, ['radialGradient', 'circle'], true) && self::coordinate($value),
                    'fx', 'fy' => $tag === 'radialGradient' && self::coordinate($value),
                    'offset' => $tag === 'stop' && self::coordinate($value),
                    'stop-color' => $tag === 'stop' && preg_match('/^#[0-9a-f]{6}$/iD', $value),
                    'd' => $node->nodeName === 'path' && strlen($attr->value) <= 16384
                        && preg_match('/^[Mm][MmZzLlHhVvCcSsQqTtAa0-9., +eE-]+$/D', $attr->value),
                    default => false,
                };
                if (!$allowed || $attr->namespaceURI !== null) {
                    if ($detail !== null) $detail['attribute'] = mb_substr($attr->nodeName,0,64);
                    if ($referenceType && preg_match('~^(?:url\(\s*["\']?)?(?:https?:|//|data:)~i',$value)) {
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
                if (!$child instanceof \DOMElement || count($stack) >= 1024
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
        return preg_match('/^-?[0-9]{1,5}(?:\.[0-9]{1,6})?%?$/D', $value) === 1;
    }
}
