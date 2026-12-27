<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_advancedrules_read(string $type, bool $admin = false): ?array
{
    global $db;
    if (!in_array($type, ['rules', 'faq'], true) || !$db->table_exists('af_rules_documents')) return null;
    $columns = $admin ? '*' : 'published,published_at';
    $result = $db->simple_select('af_rules_documents', $columns, "document='{$type}'", ['limit'=>1]);
    return $db->fetch_array($result) ?: null;
}

function af_advancedrules_encode(array $snapshot, bool $migration = false): string
{
    try {
        $json = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (JsonException $e) {
        throw new DomainException('invalid_content', 0, $e);
    }
    if (strlen($json) > ($migration ? 12 : 2) * 1024 * 1024) throw new DomainException('document_size');
    return $json;
}

function af_advancedrules_decode(string $json): array
{
    $snapshot = json_decode($json, true);
    if (!is_array($snapshot)) throw new DomainException('invalid_content');
    af_advancedrules_validate($snapshot);
    return $snapshot;
}

function af_advancedrules_validate(array $snapshot): void
{
    if (!is_string($snapshot['title'] ?? null) || mb_strlen($snapshot['title']) > 255
        || !is_string($snapshot['description'] ?? null) || !is_bool($snapshot['enabled'] ?? null)
        || !is_array($snapshot['categories'] ?? null) || !is_array($snapshot['items'] ?? null)) {
        throw new DomainException('invalid_content');
    }

    $categories = $snapshot['categories'];
    foreach (['categories'=>'next_category', 'items'=>'next_item'] as $key => $counter) {
        $rows = $snapshot[$key];
        if (!is_int($snapshot[$counter] ?? null) || $snapshot[$counter] <= max([0, ...array_keys($rows)])) {
            throw new DomainException('invalid_content');
        }
        foreach ($rows as $id => $row) {
            if (!is_int($id) || $id < 1 || !is_array($row) || !is_string($row['title'] ?? null)
                || mb_strlen($row['title']) > 255 || !is_int($row['order'] ?? null)
                || $row['order'] < 0 || $row['order'] > 4294967295) {
                throw new DomainException('invalid_content');
            }
            if ($key === 'categories') {
                $parent = $row['parent'] ?? null;
                if (!is_int($parent) || ($parent !== 0 && ($parent === $id || ($categories[$parent]['parent'] ?? null) !== 0))) {
                    throw new DomainException('invalid_parent');
                }
                if (!is_string($row['description'] ?? null)) throw new DomainException('invalid_content');
            } elseif (!is_int($row['category'] ?? null) || !isset($categories[$row['category']])) {
                throw new DomainException('invalid_parent');
            } elseif (!is_string($row['body'] ?? null)) {
                throw new DomainException('invalid_content');
            }
        }
    }
}

function af_advancedrules_sorted_groups(array $rows, string $field): array
{
    $groups = [];
    foreach ($rows as $id => $row) $groups[$row[$field]][$id] = $row;
    foreach ($groups as &$group) {
        uksort($group, static fn(int $a, int $b): int => [$group[$a]['order'], $a] <=> [$group[$b]['order'], $b]);
    }
    return $groups;
}

function af_advancedrules_write(string $type, int $revision, array $changes): void
{
    global $db, $mybb;
    if (!in_array($type, ['rules', 'faq'], true)) throw new DomainException('invalid_content');
    $changes += ['updated_at'=>TIME_NOW, 'updated_by'=>(int)$mybb->user['uid'], 'revision'=>$revision + 1];
    $assignments = [];
    foreach ($changes as $column => $value) {
        $literal = is_int($value) ? (string)$value : "'".$db->escape_string($value)."'";
        $assignments[] = '`'.$column.'`='.$literal;
    }
    // One compare-and-swap statement commits the entire document transition.
    try {
        $result = $db->write_query('UPDATE '.TABLE_PREFIX.'af_rules_documents SET '.implode(', ', $assignments)
            ." WHERE document='{$type}' AND revision={$revision}", 1);
    } catch (mysqli_sql_exception $error) {
        throw new DomainException('write_failed', 0, $error);
    }
    if ($result === false) throw new DomainException('write_failed');
    if ((int)$db->affected_rows() !== 1) throw new DomainException('stale');
}
