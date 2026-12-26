<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

function af_kb_starting_competency_rules(array $rules, bool $pinned): ?string
{
    require_once AF_ADDONS.'advancedcombatsystem/modules/Domain/CompetenceRank.php';
    if (!array_key_exists('starting_competencies', $rules)) return null;
    $rule = $rules['starting_competencies'];
    if (!is_array($rule) || array_diff(array_keys($rule), ['grants','options','limit'])
        || !is_int($rule['limit'] ?? null) || $rule['limit'] < 0) return 'rules_invalid';
    $seen = [];
    foreach (['grants','options'] as $group) {
        $rows = $rule[$group] ?? [];
        if (!is_array($rows) || !array_is_list($rows)) return 'rules_invalid';
        foreach ($rows as $row) {
            $pin = $row['definition_version'] ?? null;
            if (!is_array($row) || array_diff(array_keys($row), ['key','rank','definition_version'])
                || !af_kb_specialization_key($row['key'] ?? null) || isset($seen[$row['key']])
                || !is_int($row['rank'] ?? null) || $row['rank'] === 0 || !AF_ACS_CompetenceRank::tryFrom($row['rank'])
                || (($pinned || array_key_exists('definition_version', $row)) && !af_kb_specialization_pin_valid($pin))) {
                return 'rules_invalid';
            }
            $seen[$row['key']] = true;
        }
    }
    return null;
}

function af_kb_prepare_starting_competencies(array $rules, array &$errors): array
{
    if (!array_key_exists('starting_competencies', $rules)) return $rules;
    $issue = af_kb_starting_competency_rules($rules, false);
    if ($issue !== null) {
        $errors[] = af_kb_specialization_label($issue).' (starting_competencies)';
        return $rules;
    }
    $config = $rules['starting_competencies'];
    $keys = array_column(array_merge($config['grants'] ?? [], $config['options'] ?? []), 'key');
    $definitions = af_kb_read_competencies($keys, true)['definitions'];
    foreach (['grants','options'] as $group) {
        foreach ($config[$group] ?? [] as $index => $row) {
            $definition = $definitions[$row['key']] ?? null;
            $pin = $row['definition_version'] ?? null;
            if (empty($definition['public'])) $issue = 'reference_unavailable';
            elseif ($pin !== null && !af_kb_specialization_same_pin($pin, $definition['definition_version'])) $issue = 'reference_stale';
            else {
                $config[$group][$index]['definition_version'] = $definition['definition_version'];
                continue;
            }
            $errors[] = af_kb_specialization_label($issue).' (starting_competencies.'.$group.'.'.$index.')';
        }
    }
    $rules['starting_competencies'] = $config;
    return $rules;
}
