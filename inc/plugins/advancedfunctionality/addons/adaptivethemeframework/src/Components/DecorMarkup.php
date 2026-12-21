<?php
declare(strict_types=1);

namespace ATF\Components;

use DomainException;
use stdClass;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Layout.php';
require_once __DIR__.'/VisualContract.php';

/**
 * Nested declarative decorative composition (TS-A73/A103). The tree contains only
 * whitelisted wrapper elements, escaped text and references to registered slots;
 * no PHP, URLs, scripts, event handlers or arbitrary attributes are representable.
 */
final class DecorMarkup
{
    private const TAGS = ['div', 'span', 'section'];
    private const MAX_NODES = 64;
    private const MAX_DEPTH = 8;
    private const MAX_TEXT = 200;

    /** Validates the tree against the registry and returns the derived slot order. */
    public static function validate(string $id, mixed $tree, array $catalog): array
    {
        $entry = $catalog[$id] ?? null;
        $contract = $entry['contract'] ?? [];
        if (empty($entry['active']) || ($contract['criticality'] ?? null) !== 'presentation'
            || ($contract['type'] ?? null) === 'primitive'
            || ($contract['version'] ?? null) !== VisualContract::VERSION
            || !$tree instanceof stdClass || ($tree->type ?? null) !== 'element') {
            throw new DomainException('atf.template_contract');
        }
        $order = [];
        $nodes = 0;
        self::node($tree, $contract['slots'], $order, $nodes, 1);
        // Protected slot positions, completeness and duplicates are enforced by the layout registry.
        Layout::slots($id, $order, $catalog);
        return $order;
    }

    private static function node(stdClass $node, array $slots, array &$order, int &$count, int $depth): void
    {
        if (++$count > self::MAX_NODES || $depth > self::MAX_DEPTH) {
            throw new DomainException('atf.decor_size');
        }
        $type = $node->type ?? null;
        if ($type === 'slot') {
            if (count((array)$node) !== 2 || !is_string($node->key ?? null) || !isset($slots[$node->key])) {
                throw new DomainException('atf.template_slot');
            }
            $order[] = $node->key;
            return;
        }
        if ($type === 'text') {
            if (count((array)$node) !== 2 || !is_string($node->value ?? null)
                || !preg_match('/^.{1,'.self::MAX_TEXT.'}$/us', $node->value)) {
                throw new DomainException('atf.decor_schema');
            }
            return;
        }
        if ($type !== 'element' || !in_array($node->tag ?? null, self::TAGS, true)
            || !is_array($node->children ?? null) || !array_is_list($node->children)
            || array_diff(array_keys((array)$node), ['type', 'tag', 'class', 'children'])) {
            throw new DomainException('atf.decor_schema');
        }
        if (property_exists($node, 'class') && (!is_string($node->class)
            || !preg_match('/^atf-decor-[a-z0-9-]{1,32}$/D', $node->class))) {
            throw new DomainException('atf.decor_schema');
        }
        foreach ($node->children as $child) {
            if (!$child instanceof stdClass) throw new DomainException('atf.decor_schema');
            self::node($child, $slots, $order, $count, $depth + 1);
        }
    }

    /** Emits a validated tree; slot HTML is supplied by the contract renderer. */
    public static function render(stdClass $tree, array $slotHtml): string
    {
        $html = '';
        self::emit($tree, $slotHtml, $html);
        return $html;
    }

    private static function emit(stdClass $node, array $slotHtml, string &$html): void
    {
        if ($node->type === 'slot') {
            $html .= $slotHtml[$node->key] ?? '';
            return;
        }
        if ($node->type === 'text') {
            $html .= htmlspecialchars_uni($node->value);
            return;
        }
        $html .= '<'.$node->tag.(isset($node->class) ? ' class="'.htmlspecialchars_uni($node->class).'"' : '').'>';
        foreach ($node->children as $child) self::emit($child, $slotHtml, $html);
        $html .= '</'.$node->tag.'>';
    }
}
