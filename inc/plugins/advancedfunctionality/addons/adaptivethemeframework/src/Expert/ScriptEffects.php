<?php
declare(strict_types=1);

namespace ATF\Expert;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Parse a bounded subset of JavaScript consisting of literal Visual API calls. */
final class ScriptEffects
{
    public const LIMIT = 24;

    public static function parse(string $source, array $components): array
    {
        $operations = [];
        foreach (preg_split('/\R/', $source) as $index => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '//')) continue;
            if (count($operations) >= self::LIMIT) throw new \DomainException('atf.script_limit');
            if (preg_match('/^ATFVisual\.effect\("([a-z][a-z0-9.-]{0,95})",\s*"(fade|glow|rise)",\s*"(load|hover)",\s*([1-9][0-9]{1,3})\);$/D', $line, $match)
                && isset($components[$match[1]]) && (int)$match[4] >= 100 && (int)$match[4] <= 3000) {
                $operations[] = ['effect', $match[1], $match[2], $match[3], (int)$match[4]];
            } elseif (preg_match('/^ATFVisual\.log\(("(?:[^"\\\\\x00-\x1f]|\\\\["\\\\]){0,120}")\);$/uD', $line, $match)) {
                $operations[] = ['log', json_decode($match[1], true, 2, JSON_THROW_ON_ERROR)];
            } else {
                throw new \DomainException('atf.script_preview_operation:'.($index + 1));
            }
        }
        return $operations;
    }
}
