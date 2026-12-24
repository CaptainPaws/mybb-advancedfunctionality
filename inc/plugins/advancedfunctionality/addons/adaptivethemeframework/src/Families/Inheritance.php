<?php
declare(strict_types=1);

namespace ATF\Families;

use DomainException;
use stdClass;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Inheritance
{
    /** Materialize base-first lineage. Arrays are atomic, maps merge by stable key. */
    public static function flatten(array $lineage, array $optional = []): stdClass
    {
        $resolved = null;
        foreach ($lineage as $family) {
            $data = $family->config();
            $pin = $data->extends;
            if ($pin !== null && ($resolved === null || $pin->family !== $resolved->id
                || $pin->revision !== $revision)) {
                throw new DomainException('atf.invalid_lineage');
            }
            if ($resolved !== null && $pin === null) {
                throw new DomainException('atf.multiple_roots');
            }
            $revision = $family->revision;
            $data->extends = null;
            // A family override shadows the same ID in foundation/semantic only within this revision.
            foreach ($data->tokens->family as $id => $entry) {
                unset($data->tokens->foundation->$id, $data->tokens->semantic->$id);
            }
            if ($resolved !== null) {
                foreach (['foundation', 'semantic'] as $level) {
                    foreach ($data->tokens->$level as $id => $entry) {
                        if (!in_array($entry->{'$op'} ?? null, ['inherit', 'reset'], true)) {
                            unset($resolved->tokens->family->$id);
                        }
                    }
                }
            }
            $resolved = self::merge($resolved ?? new stdClass(), $data, '', $optional);
            $resolved->extensions->javascript = $data->extensions->javascript;
        }
        return $resolved ?? throw new DomainException('atf.empty_lineage');
    }

    private static function merge(stdClass $base, stdClass $patch, string $path, array $optional): stdClass
    {
        foreach ($patch as $key => $value) {
            $field = $path.'/'.$key;
            if (str_contains((string)$key, '/')) {
                throw new DomainException('atf.invalid_path');
            }
            if ($value instanceof stdClass && property_exists($value, '$op')) {
                $op = $value->{'$op'};
                if (in_array($op, ['reset', 'inherit'], true) && count((array)$value) === 1) {
                    continue;
                }
                if ($op === 'disable' && count((array)$value) === 1) {
                    if ($path === '/tokens/context') {
                        require_once dirname(__DIR__).'/Tokens/Resolver.php';
                        if (isset(\ATF\Tokens\Resolver::core()[$key]['target'])) {
                            $base->$key = $value;
                            continue;
                        }
                    }
                    if (in_array($field, $optional, true)) {
                        unset($base->$key);
                        continue;
                    }
                }
                if (!in_array($op, ['replace', 'override'], true) || count((array)$value) !== 2
                    || !property_exists($value, 'value')) {
                    throw new DomainException('atf.invalid_override');
                }
                $value = $value->value;
                if ($op === 'replace') {
                    unset($base->$key);
                }
            }
            if ($value instanceof stdClass) {
                $previous = $base->$key ?? null;
                $token = str_starts_with($field, '/tokens/') && substr_count($field, '/') === 3;
                // Replacing a pinned material must also remove any inherited texture or color source it omits.
                $pinnedMaterial = $path === '/materials' && isset($value->resourceRevisionId);
                $atomic = $token || $pinnedMaterial || $path === '/animations/atf.managed';
                $base->$key = self::merge(!$atomic && $previous instanceof stdClass ? $previous : new stdClass(),
                    $value, $field, $optional);
            } elseif ($value !== [] || !str_starts_with($field, '/extensions/') || !isset($base->$key)) {
                $base->$key = $value;
            }
        }
        return $base;
    }
}
