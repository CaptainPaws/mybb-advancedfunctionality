<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/legacy_competencies.php';

function af_cwf_cmp_preview_request(int $sheetId): never
{
    global $db;
    $error = static function (string $code, int $status): never {
        af_atf_json_response(['error'=>af_cwf_cmp_label($code)],$status);
        exit;
    };
    if (!$db->table_exists(AF_CS_SHEETS_TABLE)) $error('operation_denied',403);
    $sheet = $db->fetch_array($db->simple_select(AF_CS_SHEETS_TABLE,'tid','id='.$sheetId,['limit'=>1]));
    $correction = ($_POST['correction'] ?? '') === '1';
    $raw = $_POST['starting'] ?? '';
    if (!$sheet || !is_string($raw) || strlen($raw) > 65535) $error('operation_denied',403);
    try {
        $subject = AF_CWF_LegacyCompetencies::subject((int)$sheet['tid'],$correction);
        if (!$subject || (int)$subject['sheet']['id'] !== $sheetId) $error('operation_denied',403);
        $view = AF_CWF_LegacyCompetencies::preview($subject,$raw,$correction);
        if ($view === null) $error('operation_state_changed',409);
        if (isset($view['error'])) af_atf_json_response($view,409);
        af_atf_json_response($view);
    } catch (Throwable $failure) {
        $error($failure->getMessage() === 'operation_recovery_required'
            ? 'operation_recovery_required' : 'operation_retry',409);
    }
    exit;
}

function af_cwf_cmp_write_request(): never
{
    global $mybb;
    $token = $_POST['my_post_key'] ?? null;
    if ($mybb->request_method !== 'post' || empty($mybb->user['uid']) || !is_string($token)
        || !verify_post_check($token,true)) {
        af_atf_json_response(['error'=>af_cwf_cmp_label('operation_denied')],403);
    }
    $integer = static function (string $key): ?int {
        $value = $_POST[$key] ?? null;
        return is_string($value) ? AF_ACS_StartingCompetencyPolicy::integer($value) : null;
    };
    $tid = $integer('tid');
    $revision = $integer('revision');
    $action = match ($_POST['workflow_action'] ?? '') {
        'submit'=>AF_CWF_CharacterOperationAction::Submit,
        'approve'=>AF_CWF_CharacterOperationAction::Approve,
        'reject'=>AF_CWF_CharacterOperationAction::Reject,
        'correct'=>AF_CWF_CharacterOperationAction::Correct,
        default=>null,
    };
    $raw = $_POST['starting'] ?? '';
    $permit = $_POST['permit'] ?? '';
    $reason = $_POST['reason'] ?? '';
    if (!$action || !$tid || $revision === null || !is_string($raw) || strlen($raw) > 65535
        || !is_string($permit) || strlen($permit) > 64 || !is_string($reason) || strlen($reason) > 2000) {
        af_atf_json_response(['error'=>af_cwf_cmp_label('operation_denied')],400);
    }
    try {
        $result = AF_CWF_LegacyCompetencies::execute($tid,$action,$revision,$raw,$permit,
            ($_POST['acknowledgement'] ?? '') === '1',trim($reason));
    } catch (Throwable $failure) {
        $result = match ($failure->getMessage()) {
            'operation_recovery_required','operation_configuration','operation_state_changed'=>$failure->getMessage(),
            default=>'operation_retry',
        };
        error_log('CharacterWorkflow legacy competencies: '.$result.' tid='.$tid);
    }
    $success = in_array($result,['completed','corrected','pending','rejected','conflict'],true);
    if (in_array($action,[AF_CWF_CharacterOperationAction::Approve,AF_CWF_CharacterOperationAction::Reject],true)
        && $result !== 'operation_denied') {
        $url = af_charactersheets_url(['action'=>'af_cwf_legacy_competencies_review','tid'=>$tid,'status'=>$result]);
        header('Location: '.$url,true,303);
        exit;
    }
    $message = af_cwf_cmp_label($result);
    af_atf_json_response($success ? ['status'=>$result,'message'=>$message] : ['error'=>$message],
        $success ? 200 : ($result === 'operation_denied' ? 403 : 409));
    exit;
}

function af_cwf_cmp_picker(int $sheetId, int $tid, ?AF_CWF_LegacyCompetencySelection $correction = null): string
{
    global $mybb;
    $labels = af_atf_cmp_form_labels();
    $labels['workflow'] = [];
    foreach (['send','confirm','correct','reason','acknowledge','acknowledge_correction','quota_loss','remaining','available',
        'sending','selection_required'] as $key) $labels['workflow'][$key] = af_cwf_cmp_label($key);
    $tokens = [];
    if ($correction) {
        foreach ($correction->record['items'] as $item) {
            $tokens[] = af_atf_cmp_token($item,-$tid,$correction->record['policy']);
        }
    }
    $write = rtrim($mybb->settings['bburl'],'/').'/misc.php?action=af_cwf_legacy_competencies_write';
    $form = '<form method="post"><input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'">'
        .af_atf_cmp_controls(af_atf_spec_form_attributes(0,$tid,0,$labels).' data-legacy-sheet="'.$sheetId.'" data-write="'
            .htmlspecialchars_uni($write).'"'.($correction ? ' data-correction="1"' : ''), 'starting', $tokens).'</form>';
    $title = $correction ? af_cwf_cmp_label('correct') : af_cwf_cmp_label('open');
    return af_atf_spec_asset_tags().'<details><summary>'.htmlspecialchars_uni($title).'</summary>'.$form.'</details>';
}

function af_cwf_cmp_review_route(): never
{
    global $mybb, $templates, $headerinclude;
    if (empty($mybb->user['uid']) || !AF_CWF_LegacyCompetencies::enabled()
        || !af_kb_can_view() || !AF_CWF_CharacterOperationStore::ready()) {
        error_no_permission();
        exit;
    }
    $tid = $mybb->get_input('tid',MyBB::INPUT_INT);
    $title = af_cwf_cmp_label('queue');
    try {
        if ($tid > 0) {
            $subject = AF_CWF_LegacyCompetencies::subject($tid,true);
            if (!$subject) {
                error_no_permission();
                exit;
            }
            $rows = af_cwf_cmp_review_detail($tid,$subject);
        } else {
            $rows = af_cwf_cmp_review_queue(max(0,$mybb->get_input('before',MyBB::INPUT_INT)));
        }
    } catch (Throwable $failure) {
        $rows = '<p role="status">'.htmlspecialchars_uni(af_cwf_cmp_label('operation_recovery_required')).'</p>';
        error_log('CharacterWorkflow legacy competencies: review data unavailable tid='.$tid);
    }

    $page_title = htmlspecialchars_uni($title);
    $sheet_inner = '<main class="af-cs-page atf-active"><section class="af-cs-arpg-panel"><h1>'.$page_title.'</h1>'.$rows.'</section></main>';
    $sheet_surface_attributes = '';
    $sheet_page_shell_class = 'pun atf-page-shell ';
    $headerinclude .= "\n".AF_CS_ASSET_MARK."\n";
    af_charactersheets_ensure_assets_in_headerinclude();
    eval("\$page = \"".$templates->get('charactersheet_fullpage')."\";");
    output_page(af_charactersheets_canonicalize_assets_html($page));
    exit;
}

function af_cwf_cmp_review_queue(int $before): string
{
    global $db, $mybb;
    $forums = array_unique([...af_cwf_get_pending_forum_ids(),...af_cwf_get_target_forum_ids()]);
    $all = $own = [];
    foreach ($forums as $fid) {
        $permissions = AF_CWF_LegacyCompetencies::forumAccess($fid);
        if ($permissions === null || !AF_CWF_LegacyCompetencies::canReviewForum($fid)) continue;
        if (empty($permissions['canonlyviewownthreads'])) $all[] = (int)$fid;
        else $own[] = (int)$fid;
    }
    if (!$all && !$own) {
        error_no_permission();
        exit;
    }
    $clauses = [];
    if ($all) $clauses[] = 't.fid IN ('.implode(',',$all).')';
    if ($own) $clauses[] = '(t.uid='.(int)$mybb->user['uid'].' AND t.fid IN ('.implode(',',$own).'))';
    $table = TABLE_PREFIX.AF_CWF_CharacterOperationStore::OPERATIONS;
    $type = AF_CWF_CharacterOperationStore::literal(AF_CWF_LegacyCompetencies::TYPE->value);
    $cursor = $before > 0 ? ' AND o.tid<'.$before : '';
    $query = AF_CWF_CharacterOperationStore::query("SELECT o.tid,o.initiator_uid,t.subject
        FROM `{$table}` o JOIN ".TABLE_PREFIX."threads t ON t.tid=o.tid
        WHERE o.operation_type={$type} AND o.state='pending'{$cursor} AND t.visible=1 AND ("
        .implode(' OR ',$clauses).') ORDER BY o.tid DESC LIMIT 26');
    $rows = [];
    while ($row = $db->fetch_array($query)) $rows[] = $row;
    if (!$rows) return '<p>'.htmlspecialchars_uni(af_cwf_cmp_label('queue_empty')).'</p>';
    $html = '<ul>';
    foreach (array_slice($rows,0,25) as $row) {
        $link = af_charactersheets_url(['action'=>'af_cwf_legacy_competencies_review','tid'=>(int)$row['tid']]);
        $html .= '<li><a href="'.htmlspecialchars_uni($link).'">'.htmlspecialchars_uni($row['subject'])
            .'</a> · #'.(int)$row['tid'].' · UID '.(int)$row['initiator_uid'].'</li>';
    }
    $html .= '</ul>';
    if (count($rows) > 25) {
        $link = af_charactersheets_url(['action'=>'af_cwf_legacy_competencies_review','before'=>(int)$rows[24]['tid']]);
        $html .= '<a href="'.htmlspecialchars_uni($link).'">'.htmlspecialchars_uni(af_cwf_cmp_label('next_page')).'</a>';
    }
    return $html;
}

function af_cwf_cmp_review_detail(int $tid, array $subject): string
{
    global $mybb;
    $queue = af_charactersheets_url(['action'=>'af_cwf_legacy_competencies_review']);
    $html = '<p><a href="'.htmlspecialchars_uni($queue).'">'.htmlspecialchars_uni(af_cwf_cmp_label('queue')).'</a></p>'
        .'<h2>'.htmlspecialchars_uni($subject['thread']['subject']).' · #'.$tid.'</h2>';
    $operation = AF_CWF_LegacyCompetencies::read($tid);
    if ($operation === null) return $html.'<p>'.htmlspecialchars_uni(af_cwf_cmp_label('no_operation')).'</p>';
    $selected = AF_CWF_LegacyCompetencySelection::read($operation->payload);
    $notice = $mybb->get_input('status');
    if (in_array($notice,['operation_configuration','operation_retry','operation_state_changed',
        'operation_recovery_required','validation_unavailable','reason_invalid'],true)) {
        $html .= '<p role="status">'.htmlspecialchars_uni(af_cwf_cmp_label($notice)).'</p>';
    }
    $html .= '<p>'.htmlspecialchars_uni(af_cwf_cmp_label($operation->state->value)).' · UID '.$operation->initiator.'</p>'
        .af_cwf_cmp_review_choices($selected);
    if ($operation->state === AF_CWF_CharacterOperationState::Pending) {
        $diagnostic = AF_CWF_LegacyCompetencies::reviewValidation($subject,$operation);
        $url = rtrim($mybb->settings['bburl'],'/').'/misc.php?action=af_cwf_legacy_competencies_write';
        $html .= '<p>'.htmlspecialchars_uni(af_cwf_cmp_label($diagnostic === '' ? 'validated' : $diagnostic)).'</p>'
            .'<form method="post" action="'.htmlspecialchars_uni($url).'"><input type="hidden" name="my_post_key" value="'
            .htmlspecialchars_uni($mybb->post_code).'"><input type="hidden" name="tid" value="'.$tid.'">'
            .'<input type="hidden" name="revision" value="'.$operation->revision.'">'
            .'<label>'.htmlspecialchars_uni(af_cwf_cmp_label('reason')).' <input type="text" name="reason" maxlength="500"></label> '
            .'<button type="submit" class="atf-button" name="workflow_action" value="approve">'.htmlspecialchars_uni(af_cwf_cmp_label('approve')).'</button> '
            .'<button type="submit" class="atf-button atf-button--secondary" name="workflow_action" value="reject">'
            .htmlspecialchars_uni(af_cwf_cmp_label('reject')).'</button></form>';
    } elseif ($operation->state === AF_CWF_CharacterOperationState::Completed && AF_CWF_LegacyCompetencies::canCorrect((int)$subject['thread']['fid'])) {
        $html .= af_cwf_cmp_picker((int)$subject['sheet']['id'],$tid,$selected);
    }
    return $html.af_cwf_cmp_review_history($tid,max(0,$mybb->get_input('history_before',MyBB::INPUT_INT)));
}

function af_cwf_cmp_review_choices(AF_CWF_LegacyCompetencySelection $selection): string
{
    $rows = [];
    foreach ($selection->record['grants'] as $grant) $rows[] = $grant + ['group'=>'grant'];
    array_push($rows,...$selection->record['items']);
    $definitions = af_atf_spec_public_competency_definitions(array_column($rows,'key'));
    $html = '<ul>';
    foreach ($rows as $row) {
        $definition = $definitions[$row['key']] ?? null;
        $rank = AF_ACS_CompetenceRank::from($row['rank']);
        $title = $definition && af_kb_specialization_same_pin($row['definition_version'],$definition['definition_version'])
            ? $definition['title'] : af_atf_spec_label('stale_choice');
        $html .= '<li>'.htmlspecialchars_uni($title.' · '.af_kb_competency_label('rank_'.strtolower($rank->name))
            .' · '.af_atf_cmp_label($row['group'])).'</li>';
    }
    $html .= '</ul>';
    $quota = $selection->quota();
    foreach ($quota['used'] as $group=>$used) {
        $html .= '<p>'.htmlspecialchars_uni(af_atf_cmp_label($group).' · '.strtr(af_atf_spec_label('count'), [
            '{count}'=>(string)$used, '{limit}'=>(string)($used + $quota['remaining'][$group]),
        ])).'</p>';
    }
    return $html;
}

function af_cwf_cmp_review_history(int $tid, int $before): string
{
    $events = AF_CWF_CharacterOperationStore::history($tid,AF_CWF_LegacyCompetencies::TYPE,$before);
    // Warm only the visible catalog entries used by this bounded page.
    $selections = $keys = [];
    foreach (array_slice($events,0,25) as $event) {
        $payload = json_decode($event['payload'],true,512,JSON_THROW_ON_ERROR);
        $entry = AF_CWF_LegacyCompetencySelection::read($payload);
        $selections[(int)$event['revision']] = $entry;
        array_push($keys,...array_column([...$entry->record['items'],...$entry->record['grants']],'key'));
    }
    af_atf_spec_public_competency_definitions(array_unique($keys));
    $html = '<details'.($before ? ' open' : '').'><summary>'.htmlspecialchars_uni(af_cwf_cmp_label('history')).'</summary>';
    foreach (array_slice($events,0,25) as $event) {
        $revision = (int)$event['revision'];
        $label = $event['action'] === AF_CWF_CharacterOperationAction::Correct->value ? 'corrected' : $event['state'];
        $html .= '<details><summary>#'.$revision.' · '.htmlspecialchars_uni(af_cwf_cmp_label($label))
            .' · UID '.(int)$event['actor_uid'].' · '.htmlspecialchars_uni(my_date('relative',(int)$event['dateline'])).'</summary>';
        if ($event['reason'] !== '') $html .= '<p>'.htmlspecialchars_uni($event['reason']).'</p>';
        if ($event['diagnostic'] !== '') $html .= '<p>'.htmlspecialchars_uni(af_cwf_cmp_label($event['diagnostic'])).'</p>';
        $html .= af_cwf_cmp_review_choices($selections[$revision]).'</details>';
    }
    if (count($events) > 25) {
        $url = af_charactersheets_url(['action'=>'af_cwf_legacy_competencies_review','tid'=>$tid,'history_before'=>(int)$events[24]['revision']]);
        $html .= '<p><a href="'.htmlspecialchars_uni($url).'">'.htmlspecialchars_uni(af_cwf_cmp_label('next_page')).'</a></p>';
    }
    return $html.'</details>';
}
