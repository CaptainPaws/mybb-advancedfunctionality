<?php
declare(strict_types=1);

namespace ATF\Assets;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Quarantine preflight only. Never returns markup and never grants publication. */
final class SvgInspector
{
    public static function inspect(string $bytes, ?string $prefix = null): array
    {
        if (!class_exists(\DOMDocument::class) || strlen($bytes) > 524288
            || !preg_match('//u', $bytes) || str_contains($bytes, "\0")
            || str_contains($bytes, '<!') || str_contains($bytes, '<?')) {
            throw new DomainException('atf.svg_envelope');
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
        $children = [
            'svg' => ['g', 'path', 'defs'],
            'g' => ['g', 'path'],
            'defs' => ['linearGradient', 'radialGradient'],
            'linearGradient' => ['stop'],
            'radialGradient' => ['stop'],
        ];
        $nodes = 0;
        $paths = 0;
        $stack = [[$root, 0]];
        while ($stack) {
            [$node, $depth] = array_pop($stack);
            if (++$nodes > 1024 || $depth > 24 || $node->namespaceURI !== 'http://www.w3.org/2000/svg'
                || $node->prefix !== '' && $node->prefix !== null) {
                throw new DomainException('atf.svg_node');
            }
            foreach ($node->attributes as $attr) {
                $tag = $node->localName;
                $gradient = in_array($tag, ['linearGradient', 'radialGradient'], true);
                $value = $attr->value;
                $allowed = match ($attr->nodeName) {
                    'viewBox' => $depth === 0,
                    'fill' => in_array($tag, ['path', 'g'], true)
                        && (preg_match('/^(none|#[0-9a-f]{6})$/iD', $value)
                            || preg_match('/^url\(#('.$idPattern.')\)$/D', $value)),
                    'id' => $gradient && preg_match('/^'.$idPattern.'$/D', $value),
                    'gradientUnits' => $gradient && in_array($value, ['objectBoundingBox', 'userSpaceOnUse'], true),
                    'x1', 'x2', 'y1', 'y2' => $tag === 'linearGradient' && self::coordinate($value),
                    'cx', 'cy', 'r', 'fx', 'fy' => $tag === 'radialGradient' && self::coordinate($value),
                    'offset' => $tag === 'stop' && self::coordinate($value),
                    'stop-color' => $tag === 'stop' && preg_match('/^#[0-9a-f]{6}$/iD', $value),
                    'd' => $node->nodeName === 'path' && strlen($attr->value) <= 16384
                        && preg_match('/^[Mm][MmZzLlHhVvCcSsQqTtAa0-9., +eE-]+$/D', $attr->value),
                    default => false,
                };
                if (!$allowed || $attr->namespaceURI !== null) {
                    throw new DomainException('atf.svg_attribute');
                }
                if ($attr->name === 'id') {
                    if (isset($ids[$value])) throw new DomainException('atf.svg_duplicate_id');
                    $ids[$value] = $attr;
                } elseif ($attr->name === 'fill' && str_starts_with($value, 'url(')) {
                    $references[] = [$attr, substr($value, 5, -1)];
                }
            }
            if ($node->nodeName === 'path') {
                if (!$node->hasAttribute('d') || $node->hasChildNodes()) {
                    throw new DomainException('atf.svg_path');
                }
                ++$paths;
            }
            foreach ($node->childNodes as $child) {
                if (!$child instanceof \DOMElement || count($stack) >= 1024
                    || !in_array($child->localName, $children[$node->localName] ?? [], true)) {
                    throw new DomainException('atf.svg_child');
                }
                $stack[] = [$child, $depth + 1];
            }
        }
        if (!$paths) {
            throw new DomainException('atf.svg_empty');
        }
        foreach ($references as [$attr, $target]) {
            if (!isset($ids[$target])) throw new DomainException('atf.svg_missing_gradient');
            if ($prefix !== null) $attr->value = 'url(#'.$prefix.hash('sha256', $target).')';
        }
        $result = ['viewBox' => array_map('floatval', $box), 'paths' => $paths, 'nodes' => $nodes];
        if ($prefix !== null) {
            if (!preg_match('/^atf-[a-f0-9]{16}-$/D', $prefix)) throw new DomainException('atf.svg_id_prefix');
            foreach ($ids as $id => $attr) {
                $attr->value = $prefix.hash('sha256', $id);
            }
            $markup = $doc->saveXML($root);
            if (!is_string($markup) || strlen($markup) > 524288) throw new DomainException('atf.svg_output');
            $result['markup'] = $markup;
        }
        return $result;
    }

    private static function coordinate(string $value): bool
    {
        return preg_match('/^-?[0-9]{1,5}(?:\.[0-9]{1,6})?%?$/D', $value) === 1;
    }
}
