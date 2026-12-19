<?php
declare(strict_types=1);

namespace ATF\Assets;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Quarantine preflight only. Never returns markup and never grants publication. */
final class SvgInspector
{
    public static function inspect(string $bytes): array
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
        $nodes = 0;
        $paths = 0;
        $stack = [[$root, 0]];
        while ($stack) {
            [$node, $depth] = array_pop($stack);
            if (++$nodes > 1024 || $depth > 24 || $node->namespaceURI !== 'http://www.w3.org/2000/svg'
                || ($depth && !in_array($node->nodeName, ['g', 'path'], true))) {
                throw new DomainException('atf.svg_node');
            }
            foreach ($node->attributes as $attr) {
                $allowed = match ($attr->nodeName) {
                    'viewBox' => $depth === 0,
                    'fill' => preg_match('/^(none|#[0-9a-f]{6})$/iD', $attr->value),
                    'd' => $node->nodeName === 'path' && strlen($attr->value) <= 16384
                        && preg_match('/^[Mm][MmZzLlHhVvCcSsQqTtAa0-9., +eE-]+$/D', $attr->value),
                    default => false,
                };
                if (!$allowed || $attr->namespaceURI !== null) {
                    throw new DomainException('atf.svg_attribute');
                }
            }
            if ($node->nodeName === 'path') {
                if (!$node->hasAttribute('d') || $node->hasChildNodes()) {
                    throw new DomainException('atf.svg_path');
                }
                ++$paths;
            }
            foreach ($node->childNodes as $child) {
                if (!$child instanceof \DOMElement || count($stack) >= 1024) {
                    throw new DomainException('atf.svg_child');
                }
                $stack[] = [$child, $depth + 1];
            }
        }
        if (!$paths) {
            throw new DomainException('atf.svg_empty');
        }
        return ['viewBox' => array_map('floatval', $box), 'paths' => $paths, 'nodes' => $nodes];
    }
}
