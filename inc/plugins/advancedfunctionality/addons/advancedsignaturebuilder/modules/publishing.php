<?php
if (!defined('IN_MYBB')) die('No direct access');
/** Runs before UserDataHandler::verify_signature(), never replaces it. */
function af_asb_start(): void {
    global $mybb,$error;
    $action=(string)$mybb->get_input('action');if (!in_array($action,['editsig','do_editsig'],true)) return;
    $uid=(int)($mybb->user['uid']??0);$api=(string)$mybb->get_input('af_asb_api');
    if ($api!=='') {
        $GLOBALS['af_disable_pre_output']=true; // JSON embeds HTML; response-aware asset hooks must not rewrite it.
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: private, no-store');
        try {echo json_encode(['ok'=>true,'data'=>af_asb_api($api,$uid)],JSON_HEX_TAG|JSON_HEX_AMP|JSON_THROW_ON_ERROR);}
        catch(Throwable $e){http_response_code($e instanceof InvalidArgumentException?422:403);echo json_encode([
            'ok'=>false,'error'=>$e->getMessage(),'field'=>$e instanceof AF_ASB_FieldException?$e->field:null],JSON_HEX_TAG|JSON_HEX_AMP);}
        exit;
    }
    if ($action!=='do_editsig' || $mybb->request_method!=='post' || (string)$mybb->get_input('af_signature_builder')!=='1') return;
    try {
        if (!af_asb_enabled() || !af_asb_can_edit() || !af_asb_asset_allowed('editor') || !verify_post_check($mybb->get_input('my_post_key'),true)) throw new RuntimeException('Нет доступа или неверный CSRF-токен.');
        if (!af_asb_available()) throw new RuntimeException('Обновите AdvancedSignatureBuilder через ACP.');
        $v=af_asb_decode($mybb->get_input('af_signature_model'));$GLOBALS['af_asb_submitted']=$v;
        if (!af_asb_custom_allowed()) {
            $v=af_asb_preserve_custom($v,$uid);
            // A deliberate publication while ACP disables custom code never publishes an inactive block.
            $v['custom_enabled']=false;
        }
        $v=af_asb_validate($v,$uid,true,true);
        $row=af_asb_publish_snapshot($uid);
        $native=(string)$row['native_signature'];
        $revision=$mybb->get_input('af_asb_revision');
        if (!hash_equals(af_asb_publication_revision($native,$row),$revision)) {
            throw new InvalidArgumentException('Подпись изменилась после открытия редактора. Обновите страницу перед публикацией.');
        }
        if ($native!=='' && !af_asb_owned($row,$native) && (string)$mybb->get_input('af_sig_confirm_replace')!=='1') throw new InvalidArgumentException('Подтвердите переход: исходная подпись будет сохранена в резервной копии.');
        $compiled=af_asb_compile($v);
        af_asb_check_custom_links($v,$compiled);
        $mybb->input['signature']=$compiled;
        $GLOBALS['af_asb_pending']=['model'=>$v,'compiled'=>$compiled,'revision'=>$revision,'draft_revision'=>$mybb->get_input('af_asb_draft_revision')];
    }catch(Throwable $e){if ($e instanceof AF_ASB_FieldException) $GLOBALS['af_asb_field_error']=['field'=>$e->field,'message'=>$e->getMessage()];$error=inline_error([htmlspecialchars_uni($e->getMessage())]);$mybb->input['action']='editsig';}
}
/**
 * This is MyBB's post-validation hook. Keep its process/end hooks and redirect, then
 * write the native signature and builder metadata with a single optimistic update.
 */
function af_asb_publish_start(): void {
    global $mybb,$db,$plugins,$lang,$new_signature;
    if (!isset($GLOBALS['af_asb_pending'])) return;
    $pending=$GLOBALS['af_asb_pending'];
    $uid=(int)$mybb->user['uid'];
    try {
        $new_signature=['signature'=>$db->escape_string($pending['compiled'])];
        $plugins->run_hooks('usercp_do_editsig_process');
        if ($new_signature!==['signature'=>$db->escape_string($pending['compiled'])]
            || $mybb->get_input('signature')!==$pending['compiled']) {
            throw new RuntimeException('Другой обработчик изменил проверенную подпись. Публикация прервана.');
        }
        foreach ($pending['model']['images'] as $image) {
            if ($image['media_id'] && (!function_exists('ag_retain_owned_media') || !ag_retain_owned_media($uid,$image['media_id']))) {
                throw new RuntimeException('Gallery: не удалось закрепить изображение.');
            }
        }
        $updatePosts=$mybb->get_input('updateposts');
        af_asb_store_publication($uid,$pending,$new_signature['signature'],in_array($updatePosts,['enable','disable'],true)?$updatePosts:'');
    } catch (RuntimeException $e) {
        error(htmlspecialchars_uni($e->getMessage()));
        return;
    }
    unset($GLOBALS['af_asb_pending']);
    $plugins->run_hooks('usercp_do_editsig_end');
    redirect('usercp.php?action=editsig&af_sig_saved=1',(string)($lang->redirect_sigupdated??'Подпись сохранена.'));
}

/** Count links through the MyBB parser as well as the explicit ASB fields. */
function af_asb_check_custom_links(array $model,string $compiled,?string $html=null): void {
    if (af_asb_custom_for_model($model)['html']==='') return;
    if (!class_exists('postParser')) require_once MYBB_ROOT.'inc/class_parser.php';
    $settings=$GLOBALS['mybb']->settings;
    $native=(new postParser())->parse_message($compiled,[
        'allow_html'=>0,'allow_mycode'=>!empty($settings['sigmycode']),
        'allow_smilies'=>!empty($settings['sigsmilies']),'allow_imgcode'=>!empty($settings['sigimgcode']),
        'filter_badwords'=>1,'nofollow_on'=>1,
    ]);
    if (preg_match_all('/<a\s/i',$native)>6 || preg_match_all('/<a\s/i',$html??af_asb_render($model,false))>6) {
        af_asb_custom_error('допустимо до шести ссылок во всей подписи, включая основной текст.');
    }
}
/** Native visibility/suspension/show-sig gates ran before this hook. */
function af_asb_postbit(array &$post): void {
    if (trim((string)($post['signature']??''))==='' || !af_asb_enabled()) return;
    $uid=(int)($post['uid']??0);if ($uid<1) return;
    $html=af_asb_published_html($uid);
    if ($html!=='') $post['signature']=$html;
}
