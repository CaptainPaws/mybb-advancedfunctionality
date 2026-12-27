<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

final class AF_ACS_EpisodeRules
{
    public const FIELD = 'episode_rules';

    public static function initial(): array
    {
        return ['schema_version'=>1, 'revision'=>'1', 'previous_snapshot_id'=>null, 'sources'=>[]];
    }

    public static function fromConfiguration(array $config): ?array
    {
        if (!array_key_exists(self::FIELD, $config)) return null;
        $rules = $config[self::FIELD];
        if (!is_array($rules) || ($rules['schema_version'] ?? null) !== 1
            || !is_string($rules['revision'] ?? null) || !preg_match('/\A[1-9][0-9]{0,9}\z/D', $rules['revision'])
            || !is_array($rules['sources'] ?? null) || count($rules['sources']) > 200) {
            throw new RuntimeException('ACS_RULESET_UNAVAILABLE');
        }
        return $rules;
    }

    /** Source selection excludes presentation fields and the live read fence. */
    public static function mechanics(array $registration): array
    {
        $source = $registration['source_snapshot'];
        $definitions = [];
        foreach ($registration['pinned_abilities'] as $key=>$definition) {
            $definitions[$key] = $definition['definition_version']['fingerprint'];
        }
        foreach ($source['sources'] ?? [] as $definition) {
            if (isset($definition['type'], $definition['key'], $definition['version']['fingerprint'])) {
                $definitions[$definition['type'].':'.$definition['key']] = $definition['version']['fingerprint'];
            }
        }
        ksort($definitions);
        $projection = array_intersect_key($source, array_flip(['characteristics','base_characteristics','energy','calculation_policy','element_registry_version','status_immunities','development_modifiers']));
        $projection['resistances'] = array_map(static fn(array $row) => $row['value'], $source['resistances'] ?? []);
        if (isset($source['definition_version']['fingerprint'])) $projection['template'] = $source['definition_version']['fingerprint'];
        if (isset($source['identity']['source_fingerprint'])) $projection['owner_definition'] = $source['identity']['source_fingerprint'];
        $projection['definitions'] = $definitions;
        $projection['equipment'] = self::equipment($registration);
        $projection['specializations'] = $registration['accepted_specializations'] ?? null;
        if (isset($source['cybernetics'])) {
            $projection['implants'] = array_map(static fn(array $row): array =>
                array_intersect_key($row,['key'=>1,'slot'=>1,'pin'=>1,'active'=>1,'functional'=>1,'eligible'=>1]),
                $source['cybernetics']['installed']);
            $projection['anatomy_pins'] = $source['cybernetics']['anatomy']['pins'] ?? [];
            $projection['cybernetic_load'] = $source['cybernetics']['load'];
        }
        $competencies = $registration['pinned_competencies'] ?? null;
        $projection['competencies'] = $competencies === null ? null : [
            'ready'=>$competencies['ready'],
            'complete_base'=>$competencies['complete_base'] ?? false,
            'properties'=>$competencies['projection']['properties'] ?? [],
            'definitions'=>$competencies['definitions'] ?? [],
            'missing'=>$competencies['missing'] ?? [],
        ];
        return $projection;
    }

    public static function equipment(array $registration): array
    {
        $bindings = [];
        foreach ($registration['equipment_snapshot']['records'] ?? [] as $record) {
            if (empty($record['baseline_included'])) continue;
            $bindings[$record['slot']] = [
                'item_id'=>$record['inventory_item_id'], 'owner_uid'=>$record['owner_uid'],
                'fingerprint'=>$record['kb_ref']['version']['fingerprint'],
            ];
        }
        ksort($bindings);
        return $bindings;
    }
}
