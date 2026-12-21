<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

const AF_ATF_SPECIALIZATIONS = 'character_specializations';
const AF_ATF_SPECIALIZATION_STORAGE = 'af-atf.specializations.v1';

function af_atf_spec_label(string $key): string
{
    global $lang;
    $name = 'af_atf_spec_'.$key;
    if (isset($lang->{$name})) return (string)$lang->{$name};
    static $languages;
    $languages ??= (require __DIR__.'/../manifest.php')['lang'];
    $locale = ($lang->language ?? '') === 'russian' ? 'ru' : 'en';
    return $languages['front'][$name.'_'.$locale];
}

function af_atf_spec_boot(): bool
{
    foreach (['advancedthreadfields','charactersheets','knowledgebase','advancedcombatsystem','characterworkflow'] as $addon) {
        if (!function_exists('af_is_addon_enabled') || !af_is_addon_enabled($addon)) return false;
    }
    if (!empty($GLOBALS['af_acs_deactivated'])) return false;
    require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
    require_once AF_ADDONS.'charactersheets/modules/specialization_draft.php';
    return function_exists('af_cwf_is_allowed_forum');
}

function af_atf_spec_field(array $fields): ?array
{
    foreach ($fields as $field) {
        if ($field['type'] === AF_ATF_SPECIALIZATIONS && $field['name'] === AF_ATF_SPECIALIZATIONS) return $field;
    }
    return null;
}

function af_atf_spec_choices(array $fields, array $values): array
{
    $named = [];
    foreach ($fields as $field) {
        $value = $values[(int)$field['fieldid']] ?? null;
        if (is_string($value)) $named[$field['name']] = trim($value);
    }
    $class = $named['character_class'] ?? '';
    $archetype = $named['character_archetype'] ?? '';
    return ['class'=>$archetype !== '' && $class !== '' && $class !== $archetype ? '' : ($archetype ?: $class),
        'origin'=>af_atf_effective_origin_key($named), 'variant'=>$named['character_origin_variant'] ?? ''];
}

/** Read independently of the current forum group so transfers preserve the accepted choice. */
function af_atf_spec_stored(int $tid): string
{
    global $db;
    if ($tid <= 0 || !is_object($db) || !$db->table_exists('af_atf_values') || !$db->table_exists('af_atf_fields')) return '';
    $prefix = TABLE_PREFIX;
    $query = $db->write_query("SELECT v.value FROM {$prefix}af_atf_values v
        JOIN {$prefix}af_atf_fields f ON f.fieldid=v.fieldid WHERE v.tid={$tid} AND f.name='character_specializations'");
    return (string)$db->fetch_field($query, 'value');
}

function af_atf_spec_decode(string $raw): ?array
{
    $record = json_decode($raw, true);
    if (!is_array($record) || ($record['contract'] ?? null) !== AF_ATF_SPECIALIZATION_STORAGE
        || !is_string($record['class'] ?? null) || !is_array($record['items'] ?? null) || !array_is_list($record['items'])) return null;
    return $record;
}

function af_atf_spec_locked(int $tid, int $fid): bool
{
    global $db;
    if ($tid <= 0) return false;
    if (function_exists('af_charactersheets_is_in_accepted_forum') && af_charactersheets_is_in_accepted_forum($fid)) return true;
    if ($db->table_exists('af_charactersheets_accept')) {
        $query = $db->write_query('SELECT accepted,accepted_at FROM '.TABLE_PREFIX.'af_charactersheets_accept WHERE tid='.$tid);
        $row = $db->fetch_array($query);
        if (!empty($row['accepted']) || !empty($row['accepted_at'])) return true;
    }
    if ($db->table_exists('af_character_workflow')) {
        $query = $db->write_query('SELECT state,accepted_at,transferred_at FROM '.TABLE_PREFIX.'af_character_workflow WHERE tid='.$tid);
        $row = $db->fetch_array($query);
        return !empty($row['accepted_at']) || !empty($row['transferred_at'])
            || in_array($row['state'] ?? '', ['approved','accepted','transferred'], true);
    }
    return false;
}

/** Fence edit and acceptance on the writer connection while native handlers complete. */
function af_atf_spec_lock(int $tid): bool
{
    global $db;
    if ($tid <= 0) return true;
    static $held = [];
    if (isset($held[$tid])) return true;
    $name = 'atf-spec:'.substr(hash('sha256', TABLE_PREFIX.':'.$tid), 0, 40);
    $escaped = $db->escape_string($name);
    $query = $db->write_query("SELECT GET_LOCK('{$escaped}', 2) AS acquired", true);
    if (!$query || (int)$db->fetch_field($query, 'acquired') !== 1) return false;
    $held[$tid] = true;
    register_shutdown_function(static function () use ($db, $escaped): void {
        $db->write_query("SELECT RELEASE_LOCK('{$escaped}')", true);
    });
    return true;
}

/** Opaque form handles identify only a currently discoverable definition and version. */
function af_atf_spec_token(array $definition, int $fieldId): string
{
    global $mybb;
    $payload = json_encode([$fieldId,$definition['key'],$definition['definition_version']], JSON_THROW_ON_ERROR);
    return hash_hmac('sha256', 'atf-specializations:'.$payload, (string)($mybb->user['loginkey'] ?? ''));
}

function af_atf_spec_tokens(string $raw): ?array
{
    if ($raw === '') return [];
    if (strlen($raw) > 65535) return null;
    $items = json_decode($raw, true);
    if (!is_array($items) || !array_is_list($items)) return null;
    foreach ($items as $id) {
        if (!is_string($id) || !preg_match('/\A[a-f0-9]{64}\z/D', $id)) return null;
    }
    return $items;
}

function af_atf_spec_catalog(string $class, int $fieldId): array
{
    $empty = ['limit'=>0,'items'=>[]];
    if (!af_kb_specialization_key($class)) return $empty;
    $definition = af_kb_specialization_owner_definition('arpg_archetype', $class, false);
    $limit = $definition['rules']['specialization_limit'] ?? null;
    if (!af_kb_specialization_limit_valid($limit) || $limit === 0) return $empty;
    $items = [];
    foreach (af_kb_read_specializations($class) as $item) $items[af_atf_spec_token($item,$fieldId)] = $item;
    return ['limit'=>$limit,'items'=>$items];
}

function af_atf_spec_message(array $issues): string
{
    $code = $issues[0]['code'] ?? '';
    $key = match ($code) {
        'specialization_limit_exceeded'=>'limit',
        'specialization_selection_duplicate'=>'duplicate',
        'specialization_incompatible'=>'incompatible',
        'specialization_minimum_level_unmet','specialization_learned_rank_unmet'=>'requirements',
        'specialization_selection_version_mismatch','specialization_reference_stale','specialization_class_version_mismatch'=>'stale',
        'specialization_dependency_unavailable'=>'unavailable',
        default=>'invalid',
    };
    return af_atf_spec_label($key);
}

function af_atf_spec_validate_tokens(string $class, array $tokens, array $catalog): array
{
    $selection = [];
    foreach ($tokens as $token) {
        if (!isset($catalog['items'][$token])) return ['error'=>af_atf_spec_label('stale'),'items'=>[],'result'=>null];
        $item = $catalog['items'][$token];
        $selection[] = ['key'=>$item['key'],'definition_version'=>$item['definition_version']];
    }
    $result = (new AF_ACS_SpecializationService())->validate(af_cs_specialization_draft_context($class), $selection);
    return ['error'=>$result->ready() ? null : af_atf_spec_message($result->diagnostics),'items'=>$selection,'result'=>$result];
}

/** Existing DataHandler is the sole writer; this method returns canonical storage or an error. */
function af_atf_spec_submit(array $fields, array $incoming, array $stored, int $tid, int $fid, string $mechanic): array
{
    $field = af_atf_spec_field($fields);
    $id = (int)($field['fieldid'] ?? 0);
    $previous = $id ? (string)($stored[$id] ?? '') : ($tid > 0 ? af_atf_spec_stored($tid) : '');
    $posted = $id && array_key_exists($id, $incoming);
    $raw = $posted ? $incoming[$id] : '';
    if (!$id && $previous === '') return [];
    $error = static fn(string $key): array => ['error'=>af_atf_spec_label($key)];
    if (!af_atf_spec_lock($tid)) return $error('unavailable');
    if ($tid > 0) {
        $stored = af_atf_get_values_by_tid($tid);
        $previous = af_atf_spec_stored($tid);
    }
    $choices = af_atf_spec_choices($fields, $incoming + $stored);
    $old = af_atf_spec_decode($previous);
    if (af_atf_spec_locked($tid,$fid)) {
        $before = af_atf_spec_choices($fields, $stored);
        if (($posted && $raw !== '' && $raw !== '[]')
            || ($old && $choices['class'] !== $before['class'])) return $error('locked');
        return [];
    }
    if (!$posted && $previous === '') return [];
    $tokens = $posted && is_string($raw) ? af_atf_spec_tokens($raw) : null;
    if ($posted && $tokens === null) return $error('invalid');
    if ($posted && !$tokens) return ['id'=>$id,'value'=>''];
    if ($mechanic !== 'arpg' || !af_atf_spec_boot() || !af_cwf_is_allowed_forum($fid)) return $error('unavailable');
    if (!$posted) {
        if (!$old || $choices['class'] !== $old['class']) return $error('stale');
        $result = (new AF_ACS_SpecializationService())->validate(af_cs_specialization_draft_context($choices['class']), $old['items']);
        return $result->ready() ? [] : ['error'=>af_atf_spec_message($result->diagnostics)];
    }

    $catalog = af_atf_spec_catalog($choices['class'],$id);
    if (!$catalog['limit']) return $error('stale');
    $validated = af_atf_spec_validate_tokens($choices['class'],$tokens,$catalog);
    if ($validated['error'] !== null) return ['error'=>$validated['error']];
    return ['id'=>$id,'value'=>json_encode(['contract'=>AF_ATF_SPECIALIZATION_STORAGE,
        'class'=>$choices['class'],'items'=>$validated['items']], JSON_THROW_ON_ERROR)];
}

function af_atf_spec_preaccept(array $thread): ?string
{
    $tid = (int)$thread['tid'];
    $fid = (int)$thread['fid'];
    $stored = af_atf_spec_stored($tid);
    $configured = function_exists('af_atf_get_fields_for_forum') && af_atf_spec_field(af_atf_get_fields_for_forum($fid));
    if ($stored === '' && !$configured) return null;
    if (!af_atf_spec_lock($tid)) return af_atf_spec_label('unavailable');
    $stored = af_atf_spec_stored($tid);
    if ($stored === '') return null;
    if (!af_atf_spec_boot()) return af_atf_spec_label('unavailable');
    $record = af_atf_spec_decode($stored);
    if (!$record) return af_atf_spec_label('invalid');
    $sourceFid = $configured ? $fid : (int)(af_cwf_get_row($tid)['source_fid'] ?? 0);
    if ($sourceFid > 0) {
        $fields = af_atf_get_fields_for_forum($sourceFid);
        $choices = af_atf_spec_choices($fields, af_atf_get_values_by_tid($tid));
        if ($record['class'] !== $choices['class']) return af_atf_spec_label('stale');
    }
    $check = (new AF_ACS_SpecializationService())->validate(af_cs_specialization_draft_context($record['class']), $record['items']);
    return $check->ready() ? null : af_atf_spec_message($check->diagnostics);
}

function af_atf_spec_display(string $value): string
{
    $record = af_atf_spec_decode($value);
    if (!$record || !af_atf_spec_boot()) return $value === '' ? '' : htmlspecialchars_uni(af_atf_spec_label('unavailable'));
    $labels = [];
    foreach ($record['items'] as $pin) {
        $item = is_array($pin) && af_kb_specialization_key($pin['key'] ?? null)
            ? af_kb_specialization_owner_definition(AF_KB_SPECIALIZATION_TYPE,$pin['key'],false) : null;
        $labels[] = $item && !af_kb_specialization_rules_diagnostics($item['rules'],true)
            && af_kb_specialization_pin_valid($pin['definition_version'] ?? null)
            && af_kb_specialization_same_pin($pin['definition_version'],$item['definition_version'])
            ? af_kb_pick_text($item['entry'],'title') : af_atf_spec_label('stale_choice');
    }
    return htmlspecialchars_uni(implode(', ', $labels));
}

function af_atf_spec_render(array $field, string $value): string
{
    global $mybb;
    $tid = (int)($GLOBALS['af_atf_spec_form_tid'] ?? 0);
    $fid = (int)($GLOBALS['af_atf_context_fid'] ?? 0);
    if (af_atf_spec_locked($tid,$fid)) return af_atf_spec_display(af_atf_spec_stored($tid));
    $record = af_atf_spec_decode($value);
    $id = (int)$field['fieldid'];
    $tokens = $record ? array_map(static fn($item): string => is_array($item) && isset($item['key'],$item['definition_version']) ? af_atf_spec_token($item,$id) : str_repeat('0',64), $record['items']) : (af_atf_spec_tokens($value) ?? []);
    if (!af_atf_spec_boot() || !af_cwf_is_allowed_forum($fid)) {
        return $tokens ? htmlspecialchars_uni(af_atf_spec_label('unavailable')) : '';
    }
    $locale = [];
    foreach (['title','help','count','loading','network','retry','stale_choice','remove','compare','replace','preview','partial','race','class','fields','no_options',
        'before','after','competencies','abilities','talents','wizard','ordinary','previous','next','step','review','details','draft'] as $key) {
        $locale[$key] = af_atf_spec_label($key);
    }
    $esc = static fn(string $string): string => htmlspecialchars_uni($string);
    $names = ['character_class'=>'class','character_archetype'=>'class','character_race'=>'race',
        'character_origin'=>'race','character_origin_variant'=>'race'];
    $roleById = [];
    foreach ($GLOBALS['af_atf_context_fields'] ?? [] as $contextField) {
        if (isset($names[$contextField['name']])) $roleById[(int)$contextField['fieldid']] = $names[$contextField['name']];
    }
    return '<div class="af-atf-specializations" data-af-spec data-fid="'.$fid.'" data-tid="'.$tid.'" data-field="'.$id
        .'" data-roles="'.$esc(json_encode((object)$roleById,JSON_THROW_ON_ERROR)).'" data-endpoint="'
        .$esc(rtrim($mybb->settings['bburl'],'/').'/misc.php?action=af_atf_specializations')
        .'" data-locale="'.$esc(json_encode($locale,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)).'">'
        .'<input type="hidden" name="af_tf['.$id.']" value="'.$esc(json_encode($tokens,JSON_THROW_ON_ERROR)).'">'
        .'<div data-af-spec-status role="status" aria-live="polite"></div><div data-af-spec-options></div>'
        .'<div data-af-spec-preview aria-live="polite"></div></div>';
}

/** This read route authorizes native first-post editing or posting in the configured application forum. */
function af_atf_spec_endpoint(): void
{
    global $mybb, $db;
    $deny = static fn(int $status = 403): never =>
        af_atf_json_response(['error'=>af_atf_spec_label('unavailable')], $status);
    if ($mybb->request_method !== 'post' || empty($mybb->user['uid'])
        || !verify_post_check($mybb->get_input('my_post_key'), true) || !af_atf_spec_boot()) $deny();
    $fid = $mybb->get_input('fid', MyBB::INPUT_INT);
    $tid = $mybb->get_input('tid', MyBB::INPUT_INT);
    $uid = (int)$mybb->user['uid'];
    if ($fid <= 0 || $tid < 0) $deny();
    $forum = get_forum($fid);
    $permissions = forum_permissions($fid);
    if (!$forum || ($forum['type'] ?? '') !== 'f' || empty($forum['active']) || !empty($forum['password'])
        || empty($permissions['canview']) || empty($permissions['canviewthreads'])
        || !af_cwf_is_allowed_forum($fid)) $deny();
    if ($tid > 0) {
        $thread = $db->fetch_array($db->simple_select('threads', 'fid,uid,visible,closed,dateline,firstpost', 'tid='.$tid, ['limit'=>1]));
        $moderator = is_moderator($fid, 'caneditposts');
        $draft = (int)($thread['visible'] ?? 0) === -2;
        $canEdit = $draft ? !empty($permissions['canpostthreads']) && !empty($forum['open']) : !empty($permissions['caneditposts']);
        $editLimit = (int)($mybb->settings['edittimelimit'] ?? 0) * 60;
        $pastEditLimit = !$draft && $editLimit > 0 && (int)($thread['dateline'] ?? 0) < TIME_NOW - $editLimit;
        if (!$thread || (int)$thread['fid'] !== $fid || (int)$thread['firstpost'] <= 0
            || (!empty($permissions['canonlyviewownthreads']) && (int)$thread['uid'] !== $uid)
            || (!$moderator && ((int)$thread['uid'] !== $uid || !$canEdit || $pastEditLimit || (int)$thread['closed'] === 1
                || !in_array((int)$thread['visible'], [1,-2], true)))
            || (int)$thread['visible'] === -1 || af_atf_spec_locked($tid, $fid)) $deny();
        $stored = af_atf_get_values_by_tid($tid);
    } else {
        if (empty($permissions['canpostthreads']) || empty($forum['open']) || !empty($forum['linkto'])) $deny();
        $stored = [];
    }
    $fields = af_atf_get_fields_for_forum($fid);
    $field = af_atf_spec_field($fields);
    if (!$field || (int)$field['fieldid'] !== $mybb->get_input('field', MyBB::INPUT_INT)) $deny();
    $incoming = af_atf_read_posted_fields($fields);
    $values = $incoming + $stored;
    $choices = af_atf_spec_choices($fields, $values);
    $raw = $incoming[(int)$field['fieldid']] ?? '';
    $tokens = is_string($raw) ? af_atf_spec_tokens($raw) : null;
    if ($tokens === null) $deny(422);
    if (af_atf_character_resolve_active_mechanic($fid, $fields, array_filter($values, 'is_scalar')) !== 'arpg') {
        af_atf_json_response(['limit'=>0,'items'=>[],'error'=>$tokens ? af_atf_spec_label('stale') : null]);
    }
    $catalog = af_atf_spec_catalog($choices['class'], (int)$field['fieldid']);
    if (!$catalog['limit']) {
        af_atf_json_response(['limit'=>0,'items'=>[],'error'=>$tokens ? af_atf_spec_label('stale') : null]);
    }
    $context = af_cs_specialization_draft_context($choices['class']);
    $base = af_cs_specialization_draft_base($choices['origin'],$choices['variant'],$choices['class'],$context->level);
    $current = af_atf_spec_validate_tokens($choices['class'],$tokens,$catalog);
    $compare = $mybb->get_input('compare');
    $replace = $mybb->get_input('replace');
    $items = [];
    $comparison = null;
    foreach ($catalog['items'] as $token=>$item) {
        $selected = in_array($token,$tokens,true);
        $attempt = $selected ? $current : af_atf_spec_validate_tokens($choices['class'],
            $current['error'] === null ? [...$tokens,$token] : [$token], $catalog);
        $individual = $selected || $attempt['error'] !== null
            ? af_atf_spec_validate_tokens($choices['class'],[$token],$catalog) : $attempt;
        if (!$selected && $individual['error'] !== null) continue;
        // A conflicting/full set can still have individually available alternatives.
        $grants = [];
        foreach ($individual['result']->inputs ?? [] as $input) {
            if ($input->source->id !== 'specialization:'.$item['key']) continue;
            foreach ($input->contributions as $grant) {
                $property = $grant->property->id();
                if ($grant instanceof AF_ACS_MechanicalGrant && $grant->conditionRef === null
                    && ($input->definitionEvidence[$property]->excludedReason ?? null) === null) {
                    $grants[$property] = $grant->value instanceof AF_ACS_CompetenceRank
                        ? ['value'=>$grant->value->value,'rank'=>$grant->value->name] : true;
                }
            }
        }
        $icon = $item['icon'];
        $items[] = ['id'=>$token,'title'=>$item['title'],'description'=>$item['description'],
            'icon_class'=>af_kb_sanitize_icon_class($icon['icon_class'] ?? ''),
            'icon_url'=>af_kb_sanitize_url($icon['icon_url'] ?? ''),
            'reason'=>$attempt['error'], 'grants'=>af_atf_spec_public_grants($grants)];
        if ($compare === $token && !$selected) {
            $candidate = array_values(array_filter($tokens, static fn(string $id): bool => $id !== $replace));
            $candidate[] = $token;
            $checked = af_atf_spec_validate_tokens($choices['class'], $candidate, $catalog);
            $comparison = ['title'=>$item['title'],'error'=>$checked['error'],
                'preview'=>$checked['error'] === null ? af_atf_spec_public_preview($base,$checked['result']) : null];
        }
    }
    af_atf_json_response(['limit'=>$catalog['limit'],'items'=>$items,'error'=>$current['error'],
        'preview'=>$current['error'] === null ? af_atf_spec_public_preview($base,$current['result']) : null,
        'comparison'=>$comparison]);
}

function af_atf_spec_public_grants(array $properties): array
{
    static $names = [];
    $competencies = $abilities = $talents = $keys = [];
    foreach ($properties as $id=>$value) {
        if (str_starts_with($id,'learned_rank.') && ($value['value'] ?? 0) > 0) $keys[] = substr($id,13);
        foreach (['ability.kb:'=>'arpg_ability','permission.talent_access:'=>'arpg_talent'] as $prefix=>$type) {
            if (!str_starts_with($id,$prefix)) continue;
            if (!array_key_exists($id,$names)) {
                $entry = af_kb_specialization_owner_definition($type,substr($id,strlen($prefix)),false);
                $names[$id] = $entry ? af_kb_pick_text($entry['entry'],'title') : null;
            }
            if ($names[$id] === null) continue;
            if ($type === 'arpg_ability') $abilities[] = $names[$id];
            else $talents[] = $names[$id];
        }
    }
    $uncached = array_values(array_diff($keys,array_keys($names)));
    if ($uncached) {
        $names += array_map(static fn(array $definition): string => $definition['title'],
            af_kb_read_competencies($uncached)['definitions']);
        $names += array_fill_keys($uncached,null);
    }
    foreach ($keys as $key) {
        if (($names[$key] ?? null) === null) continue;
        $competencies[] = ['title'=>$names[$key],
            'rank'=>af_kb_competency_label('rank_'.strtolower($properties['learned_rank.'.$key]['rank']))];
    }
    return ['competencies'=>$competencies,'abilities'=>$abilities,'talents'=>$talents];
}

function af_atf_spec_public_preview(?array $base, AF_ACS_SpecializationResult $selection): ?array
{
    $result = af_cs_specialization_draft_preview($base,$selection);
    if ($result === null) return null;
    $properties = $result['properties'];
    $labels = [];
    foreach (af_kb_arpg_character_stat_registry(true) as $key=>$definition) {
        $id = in_array($key,['hp','ep'],true) ? 'maximum.'.$key : 'combat.'.($definition['acs_key'] ?? $key);
        $labels[$id] = af_atf_spec_label('stat_'.$key);
    }
    $stats = [];
    foreach ($labels as $id=>$label) {
        if (isset($base[$id],$properties[$id])) $stats[] = ['label'=>$label,'before'=>$base[$id],'after'=>$properties[$id]];
    }
    $partial = $base === null || !isset($base['maximum.ep']);
    foreach ($result['provenance'] as $entries) {
        foreach ($entries as $row) {
            if (in_array($row['exclusion_reason'] ?? '', ['draft_base_unavailable','condition_unresolved'],true)) $partial = true;
        }
    }
    return ['stats'=>$stats,'partial'=>$partial] + af_atf_spec_public_grants($properties);
}
