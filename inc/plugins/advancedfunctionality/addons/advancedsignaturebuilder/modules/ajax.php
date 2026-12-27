<?php
if (!defined('IN_MYBB')) die('No direct access');
function af_asb_api(string $operation,int $uid): array {
    global $mybb;
    if ($uid!==(int)($mybb->user['uid']??0) || !af_asb_enabled() || !af_asb_can_edit() || !af_asb_asset_allowed('editor') || $mybb->request_method!=='post' || !verify_post_check($mybb->get_input('my_post_key'),true)) throw new RuntimeException('Нет доступа или неверный CSRF-токен.');
    if (!in_array($operation,['draft','preview'],true)) throw new InvalidArgumentException('Неизвестное действие.');
    $v=af_asb_decode($mybb->get_input('af_signature_model'));
    if (!af_asb_custom_allowed()) $v=af_asb_preserve_custom($v,$uid);
    $v=af_asb_validate($v,$uid);
    $diagnostic=null;
    try {
        $preview=af_asb_preview($v,$uid);
    } catch (AF_ASB_FieldException $e) {
        if ($e->field!=='custom_code') throw $e;
        $diagnostic=$e->getMessage();
        $preview=af_asb_preview(array_replace($v,['custom_enabled'=>false]),$uid);
    }
    $reply=$preview+['custom_error'=>$diagnostic,'message'=>'Предпросмотр обновлён.'];
    if ($operation==='draft') {
        $json=json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        af_asb_write($uid,['draft_json'=>$json]);
        $reply['draft_revision']=af_asb_draft_revision(['draft_json'=>$json]);
        $reply['message']='Шаблон сохранён как черновик.';
    }
    return $reply;
}
