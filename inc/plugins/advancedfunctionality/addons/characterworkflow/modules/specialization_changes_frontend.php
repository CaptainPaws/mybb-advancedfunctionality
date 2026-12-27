<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/specialization_changes.php';

function af_cwf_specialization_change_page(int $tid, bool $staff): never
{
    global $mybb,$templates,$headerinclude;
    $escape = 'htmlspecialchars_uni';
    $label = static fn(string $key): string => htmlspecialchars_uni(af_cwf_cmp_label($key));
    $url = af_cwf_specialization_change_url($tid,$staff);
    $title = $label('specialization_change');
    $form = static fn(int $revision): string => '<form method="post" action="'.$escape($url).'">'
        .'<input type="hidden" name="my_post_key" value="'.$escape($mybb->post_code).'">'
        .'<input type="hidden" name="revision" value="'.$revision.'">';

    try {
        $subject = AF_CWF_LegacyCompetencies::subject($tid,$staff);
        if (!$subject || !AF_CWF_CharacterOperationStore::ready()) {
            error_no_permission();
            exit;
        }
        $operation = AF_CWF_CharacterOperationStore::read($tid,AF_CWF_SpecializationChanges::TYPE);
        $input = '';
        $reason = '';
        $handles = [];
        $notice = '';
        if ($mybb->request_method === 'post') {
            $token = $_POST['my_post_key'] ?? null;
            if (!is_string($token) || !verify_post_check($token,true)) {
                error_no_permission();
                exit;
            }
            $input = $mybb->get_input('workflow_action');
            $handles = array_values($mybb->get_input('selection',MyBB::INPUT_ARRAY));
            $reason = trim($mybb->get_input('reason'));
            if (strlen($reason) > 2000 || !preg_match('//u',$reason) || my_strlen($reason) > 500) {
                $input = '';
                $notice = $label('reason_invalid');
            }
            $action = AF_CWF_CharacterOperationAction::tryFrom($input);
            if (in_array($action,[AF_CWF_CharacterOperationAction::Submit,AF_CWF_CharacterOperationAction::Approve,
                AF_CWF_CharacterOperationAction::Reject],true)) {
                $result = AF_CWF_SpecializationChanges::execute($tid,$staff,$action,
                    $mybb->get_input('revision',MyBB::INPUT_INT),$handles,$mybb->get_input('permit'),$reason);
                $status = in_array($result,['pending','completed','rejected'],true) ? 'specialization_'.$result : $result;
                redirect($url,af_cwf_cmp_label($status));
                exit;
            }
        }

        $revision = $operation?->revision ?? 0;
        $html = $notice === '' ? '' : '<p role="status">'.$notice.'</p>';
        $html .= '<h2>'.$escape($subject['thread']['subject']).'</h2>';
        $pending = $operation?->state === AF_CWF_CharacterOperationState::Pending;
        if ($pending) {
            $record = AF_CWF_SpecializationChanges::selection($operation->payload);
            $view = AF_CWF_SpecializationChanges::preview($subject,null,$record);
            $html .= '<p>'.$label('specialization_pending').'</p>';
            if (isset($view['after'])) $html .= af_cwf_specialization_change_comparison($view);
            else $html .= '<p role="status">'.$escape($view['error']).'</p>';
            $html .= $form($revision);
            if ($staff && ($view['payload'] ?? null) === $operation->payload) {
                $html .= '<input type="hidden" name="permit" value="'.AF_CWF_SpecializationChanges::permit($operation->payload,$revision,'').'">'
                    .'<button class="atf-button" name="workflow_action" value="approve">'.$label('approve').'</button> ';
            }
            $html .= '<button class="atf-button atf-button--secondary" name="workflow_action" value="reject">'
                .$label($staff ? 'reject' : 'specialization_cancel').'</button></form>';
        } elseif (!$staff) {
            $view = AF_CWF_SpecializationChanges::preview($subject,$input === 'preview' ? $handles : null);
            $html .= $form($revision);
            if (isset($view['error'])) {
                $html .= '<p role="status">'.$escape($view['error']).'</p>';
                $view = AF_CWF_SpecializationChanges::preview($subject);
            }
            if (isset($view['catalog'])) {
                $selected = array_column($view['current']['items'] ?? [],'key');
                foreach ($view['catalog']['items'] as $handle=>$option) {
                    $checked = $input === 'preview' ? in_array($handle,$handles,true) : in_array($option['key'],$selected,true);
                    $html .= '<label><input type="checkbox" name="selection[]" value="'.$handle.'"'
                        .($checked ? ' checked' : '').'> '.$escape($option['title']).'</label><br>';
                }
                $html .= '<label>'.$label('reason').' <input name="reason" required maxlength="500" value="'.$escape($reason).'"></label> '
                    .'<button class="atf-button" name="workflow_action" value="preview">'.$label('specialization_preview').'</button>';
                if (isset($view['payload']) && $reason !== '') {
                    $html .= af_cwf_specialization_change_comparison($view)
                        .'<input type="hidden" name="permit" value="'.AF_CWF_SpecializationChanges::permit($view['payload'],$revision,$reason).'">'
                        .'<button class="atf-button" name="workflow_action" value="submit">'.$label('specialization_submit').'</button>';
                }
            } else {
                $html .= '<p role="status">'.$escape($view['error']).'</p>';
            }
            $html .= '</form>';
        }
        $history = AF_CWF_CharacterOperationStore::history($tid,AF_CWF_SpecializationChanges::TYPE,
            max(0,$mybb->get_input('before',MyBB::INPUT_INT)));
        if ($history) {
            $html .= '<h2>'.$label('specialization_history').'</h2><ul>';
            foreach (array_slice($history,0,25) as $event) {
                $html .= '<li>'.my_date('relative',(int)$event['dateline']).' · '.$label('specialization_'.$event['state'])
                    .($event['reason'] !== '' ? ' · '.$escape($event['reason']) : '').'</li>';
            }
            $html .= '</ul>';
            if (count($history) > 25) {
                $html .= '<a href="'.$escape($url.'&before='.(int)$history[24]['revision']).'">'.$label('specialization_older').'</a>';
            }
        }
    } catch (Throwable $error) {
        $html = '<p role="status">'.$label('operation_recovery_required').'</p>';
        error_log('CharacterWorkflow specialization change unavailable: tid='.$tid);
    }
    $page_title = $title;
    $sheet_inner = '<main class="af-cs-page atf-active"><section class="af-cs-arpg-panel"><h1>'.$title.'</h1>'.$html.'</section></main>';
    $sheet_surface_attributes = '';
    $sheet_page_shell_class = 'pun atf-page-shell ';
    $headerinclude .= "\n".AF_CS_ASSET_MARK."\n";
    af_charactersheets_ensure_assets_in_headerinclude();
    eval("\$page = \"".$templates->get('charactersheet_fullpage')."\";");
    output_page(af_charactersheets_canonicalize_assets_html($page));
    exit;
}

function af_cwf_specialization_change_comparison(array $view): string
{
    $escape = 'htmlspecialchars_uni';
    $before = af_atf_spec_present_preview($view['before']['properties'],$view['before']);
    $after = af_atf_spec_present_preview($view['before']['properties'],$view['after']);
    $html = '<ul>';
    foreach ($after['stats'] as $stat) {
        if ($stat['before'] !== $stat['after']) {
            $html .= '<li>'.$escape($stat['label'].' · '.$stat['before'].' → '.$stat['after']).'</li>';
        }
    }
    $publicRows = static fn(array $side): array => array_merge($side['abilities'],$side['talents'],
        array_map(static fn(array $row): string => $row['title'].' · '.$row['rank'],$side['competencies']));
    foreach (array_diff($publicRows($before),$publicRows($after)) as $removed) $html .= '<li>− '.$escape($removed).'</li>';
    foreach (array_diff($publicRows($after),$publicRows($before)) as $added) $html .= '<li>+ '.$escape($added).'</li>';
    return $html.'</ul>';
}
