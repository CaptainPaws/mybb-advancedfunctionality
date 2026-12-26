<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once AF_ADDONS.'advancedcombatsystem/modules/Application/StartingCompetencies.php';

const AF_ATF_STARTING_COMPETENCIES = 'character_starting_competencies';

function af_atf_cmp_label(string $key): string
{
    global $lang;
    $name = 'af_atf_cmp_'.$key;
    if (isset($lang->{$name})) return (string)$lang->{$name};
    static $labels;
    $labels ??= (require __DIR__.'/../manifest.php')['lang']['front'];
    return $labels[$name.(($lang->language ?? '') === 'russian' ? '_ru' : '_en')];
}

function af_atf_cmp_field(array $fields): ?array
{
    foreach ($fields as $field) {
        if ($field['type'] === AF_ATF_STARTING_COMPETENCIES && $field['name'] === AF_ATF_STARTING_COMPETENCIES) return $field;
    }
    return null;
}

function af_atf_cmp_stored(int $tid): string
{
    return af_atf_spec_stored($tid, AF_ATF_STARTING_COMPETENCIES);
}

function af_atf_cmp_decode(string $raw): ?array
{
    return af_atf_cmp_read_record(json_decode($raw, true));
}

function af_atf_cmp_read_record(mixed $record): ?array
{
    if (!is_array($record) || ($record['contract'] ?? null) !== AF_ACS_StartingCompetencies::CONTRACT
        || !af_kb_specialization_key($record['class'] ?? null)
        || !af_kb_specialization_pin_valid($record['class_version'] ?? null)
        || !af_kb_specialization_pin_valid($record['policy'] ?? null)) return null;
    foreach (['items','grants'] as $group) {
        if (!is_array($record[$group] ?? null) || !array_is_list($record[$group])) return null;
        foreach ($record[$group] as $row) {
            if (!is_array($row) || !af_kb_specialization_key($row['key'] ?? null)
                || !af_kb_specialization_pin_valid($row['definition_version'] ?? null)
                || !is_int($row['rank'] ?? null) || $row['rank'] === 0 || !AF_ACS_CompetenceRank::tryFrom($row['rank'])
                || ($group === 'items' && (!in_array($row['group'] ?? '', ['general','class'], true)
                    || !is_string($row['category'] ?? null)))) return null;
        }
    }
    return $record;
}

function af_atf_cmp_context(string $class, ?AF_ACS_StartingCompetencyPolicy $policy = null): array
{
    global $mybb;
    static $catalog;
    static $byClass = [];
    $cache = $policy === null;
    if ($cache && isset($byClass[$class])) return $byClass[$class];
    $policy ??= AF_ACS_StartingCompetencyPolicy::fromSettings($mybb->settings);
    $definition = af_kb_specialization_key($class) ? af_kb_specialization_owner_definition('arpg_archetype',$class,false) : null;
    $rules = $definition['rules']['starting_competencies'] ?? null;
    $active = !$policy->valid || $policy->limit !== null || array_key_exists('starting_competencies', $definition['rules'] ?? []);
    $catalog = $active ? ($catalog ??= af_kb_read_competencies()) : $catalog;
    $context = ['policy'=>$policy,'class'=>$class,'definition'=>$definition,
        'rules'=>is_array($rules) ? $rules : [], 'active'=>$active,
        'catalog'=>$active ? $catalog['definitions'] : [], 'catalog_error'=>$active ? $catalog['error'] : null];
    if ($cache) $byClass[$class] = $context;
    return $context;
}

function af_atf_cmp_token(array $row, int $fieldId, array $policy): string
{
    // Include server policy, scope, category and rank while keeping internal keys and versions out of the browser.
    return af_atf_spec_token(['key'=>'starting:'.$row['group'].':'.$row['key'], 'definition_version'=>[
        $row['definition_version'], $row['category'], $row['rank'], $policy,
    ]], $fieldId);
}

function af_atf_cmp_handles(array $context, int $fieldId): array
{
    $handles = [];
    $ranks = $context['policy']->limit > 0 ? $context['policy']->ranks : [];
    $options = is_array($context['rules']['options'] ?? null) ? $context['rules']['options'] : [];
    $classRanks = ($context['rules']['limit'] ?? 0) > 0 ? array_column($options, 'rank', 'key') : [];
    $version = $context['policy']->version();
    foreach ($context['catalog'] as $key => $item) {
        foreach (['general'=>$ranks, 'class'=>isset($classRanks[$key]) ? [$classRanks[$key]] : []] as $group=>$allowed) {
            foreach ($allowed as $rank) {
                $row = ['key'=>(string)$key,'definition_version'=>$item['definition_version'],'category'=>$item['category_key'],
                    'group'=>$group,'rank'=>$rank];
                $handles[af_atf_cmp_token($row,$fieldId,$version)] = $row;
            }
        }
    }
    return $handles;
}

function af_atf_cmp_validate(array $context, array $items, ?array $stored = null, array $learned = [],
    bool $includeClassGrants = true): AF_ACS_StartingCompetencyResult
{
    if ($context['catalog_error'] !== null) return new AF_ACS_StartingCompetencyResult('configuration');
    $result = (new AF_ACS_StartingCompetencies())->validate($context['class'],$context['definition'],$context['policy'],
        $context['catalog'],$items,$learned,$includeClassGrants);
    if ($result->record !== null && $stored !== null && $stored !== $result->record) {
        return new AF_ACS_StartingCompetencyResult('stale');
    }
    return $result;
}

function af_atf_cmp_selection(array $tokens, array $handles): ?array
{
    $items = [];
    foreach ($tokens as $token) {
        if (!isset($handles[$token])) return null;
        $items[] = $handles[$token];
    }
    return $items;
}

function af_atf_cmp_inputs(?array $record, array $definitions): array
{
    if ($record === null) return [];
    return array_map(static fn(AF_ACS_CompetencySource $source): AF_ACS_MechanicalInput =>
        $source->mechanicalInput($definitions, []), AF_ACS_StartingCompetencies::sources($record, null));
}

/** Provider writes only through the existing ATF DataHandler. */
function af_atf_cmp_submit(array $fields, array $incoming, array $stored, int $tid, int $fid, string $mechanic): array
{
    $field = af_atf_cmp_field($fields);
    $id = (int)($field['fieldid'] ?? 0);
    $previous = $tid > 0 ? af_atf_cmp_stored($tid) : '';
    if (!$id && $previous === '') return [];
    $error = static fn(string $code): array => ['error'=>af_atf_cmp_label($code)];
    if (!af_atf_spec_lock($tid)) return $error('configuration');
    if ($tid > 0) {
        $stored = af_atf_get_values_by_tid($tid);
        $previous = af_atf_cmp_stored($tid);
    }
    $posted = $id && array_key_exists($id, $incoming);
    $raw = $posted ? $incoming[$id] : '';
    $choices = af_atf_spec_choices($fields, $incoming + $stored);
    if (af_atf_spec_locked($tid,$fid)) {
        return ($posted && $raw !== '' && $raw !== '[]')
            || ($previous !== '' && $choices['class'] !== af_atf_spec_choices($fields,$stored)['class'])
            ? $error('locked') : [];
    }
    if ($mechanic !== 'arpg' || !af_atf_spec_boot() || !af_cwf_is_allowed_forum($fid)) {
        return $previous === '' && ($raw === '' || $raw === '[]') ? [] : $error('configuration');
    }
    $context = af_atf_cmp_context($choices['class']);
    if (!$context['active'] && $previous === '' && ($raw === '' || $raw === '[]')) return [];
    if (!$id) return $error('configuration');
    if ($context['policy']->valid && $context['definition'] === null && $previous === '' && ($raw === '' || $raw === '[]')) return [];
    $record = null;
    if (!$posted && $previous !== '') {
        $record = af_atf_cmp_decode($previous);
        if ($record === null) return $error('stale');
        $items = $record['items'];
    } else {
        $tokens = is_string($raw) ? af_atf_spec_tokens($raw) : null;
        $items = $tokens === null ? null : af_atf_cmp_selection($tokens, af_atf_cmp_handles($context,$id));
        if ($items === null) return $error('stale');
    }
    $result = af_atf_cmp_validate($context,$items,$record);
    if ($result->error !== null) return $error($result->error);
    return ['id'=>$id,'value'=>json_encode($result->record, JSON_THROW_ON_ERROR),
        'inputs'=>af_atf_cmp_inputs($result->record,$context['catalog'])];
}

function af_atf_cmp_preaccept(array $thread, array $fields, int $sourceFid): array
{
    $tid = (int)$thread['tid'];
    $raw = af_atf_cmp_stored($tid);
    if ($raw === '' && !af_atf_cmp_field($fields)) return [];
    if (!af_atf_spec_boot()) return ['error'=>af_atf_cmp_label('configuration')];
    $values = af_atf_get_values_by_tid($tid);
    if (af_atf_character_resolve_active_mechanic($sourceFid,$fields,$values) !== 'arpg') {
        return $raw === '' ? [] : ['error'=>af_atf_cmp_label('configuration')];
    }
    $class = af_atf_spec_choices($fields,$values)['class'];
    $context = af_atf_cmp_context($class);
    if ($raw === '') return $context['active'] ? ['error'=>af_atf_cmp_label('save_required')] : [];
    $record = af_atf_cmp_decode($raw);
    if ($record === null) return ['error'=>af_atf_cmp_label('stale')];
    $result = af_atf_cmp_validate($context,$record['items'],$record);
    return $result->error !== null ? ['error'=>af_atf_cmp_label($result->error)]
        : ['inputs'=>af_atf_cmp_inputs($result->record,$context['catalog'])];
}

function af_atf_cmp_display(string $value): string
{
    if ($value === '') return '';
    if (!af_atf_spec_boot() || !($record = af_atf_cmp_decode($value))) return htmlspecialchars_uni(af_atf_cmp_label('stale'));
    $rows = [...$record['grants'], ...$record['items']];
    $definitions = af_kb_read_competencies(array_column($rows,'key'))['definitions'];
    $names = [];
    foreach ($rows as $row) {
        $definition = $definitions[$row['key']] ?? null;
        if ($definition && af_kb_specialization_same_pin($row['definition_version'],$definition['definition_version'])) {
            $names[] = $definition['title'].' · '.af_kb_competency_label('rank_'.strtolower(AF_ACS_CompetenceRank::from($row['rank'])->name));
        }
    }
    return htmlspecialchars_uni(implode(', ', $names));
}

function af_atf_cmp_render(array $field, string $value): string
{
    $tid = (int)($GLOBALS['af_atf_spec_form_tid'] ?? 0);
    $fid = (int)($GLOBALS['af_atf_context_fid'] ?? 0);
    if (af_atf_spec_locked($tid,$fid)) return af_atf_cmp_display(af_atf_cmp_stored($tid));
    if (!af_atf_spec_boot() || !af_cwf_is_allowed_forum($fid)) return '';
    $record = af_atf_cmp_decode($value);
    $id = (int)$field['fieldid'];
    $tokens = $record ? array_map(static fn(array $row): string => af_atf_cmp_token($row,$id,$record['policy']),$record['items'])
        : (af_atf_spec_tokens($value) ?? []);
    return af_atf_cmp_controls(af_atf_spec_form_attributes($fid,$tid,$id,af_atf_cmp_form_labels()), 'af_tf['.$id.']', $tokens);
}

function af_atf_cmp_form_labels(): array
{
    $locale = [];
    foreach (['title','general','class','grant','specialization','previous','search','known','limit','stale','no_options'] as $key) {
        $locale[$key] = af_atf_cmp_label($key);
    }
    return af_atf_spec_form_labels()+['cmp'=>$locale];
}

function af_atf_cmp_controls(string $attributes, string $name, array $tokens): string
{
    return '<div data-af-cmp '.$attributes.'>'
        .'<input type="hidden" name="'.htmlspecialchars_uni($name).'" value="'.htmlspecialchars_uni(json_encode($tokens,JSON_THROW_ON_ERROR)).'">'
        .'<div data-af-cmp-status role="status" aria-live="polite"></div><div data-af-cmp-options></div>'
        .'<div data-af-spec-preview aria-live="polite"></div></div>';
}

function af_atf_cmp_public(array $context, array $handles, ?string $error, array $learned = []): array
{
    $grants = is_array($context['rules']['grants'] ?? null) ? array_column($context['rules']['grants'],null,'key') : [];
    $public = static function (array $row, array $item): array {
        return ['title'=>$item['title'],'category'=>$item['category'],'description'=>trim(strip_tags($item['description'])),
            'rank'=>af_kb_competency_label('rank_'.strtolower(AF_ACS_CompetenceRank::from($row['rank'])->name))];
    };
    $items = $automatic = [];
    foreach ($handles as $token => $row) {
        $items[] = ['id'=>$token,'group'=>$row['group'],
            'competency'=>af_atf_spec_token(['key'=>'competency:'.$row['key'],'definition_version'=>$row['definition_version']],0),
            'reason'=>isset($grants[$row['key']]) || isset($learned[$row['key']])
            ? af_atf_cmp_label('known') : null] + $public($row,$context['catalog'][$row['key']]);
    }
    foreach ($grants as $key => $row) {
        if (($context['catalog'][$key]['public'] ?? false) && is_int($row['rank'] ?? null) && AF_ACS_CompetenceRank::tryFrom($row['rank'])
            && af_kb_specialization_pin_valid($row['definition_version'] ?? null)
            && af_kb_specialization_same_pin($row['definition_version'],$context['catalog'][$key]['definition_version'])) {
            $automatic[] = $public($row,$context['catalog'][$key]);
        }
    }
    return ['items'=>$items,'grants'=>$automatic,'limits'=>['general'=>$context['policy']->ranks ? $context['policy']->limit ?? 0 : 0,
        'class'=>(int)($context['rules']['limit'] ?? 0)],'error'=>$error === null ? null : af_atf_cmp_label($error)];
}
