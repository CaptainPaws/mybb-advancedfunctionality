<?php
/** Presentation only: MyBB still owns signature visibility, parsing and storage. */
if (!defined('IN_MYBB')) die('No direct access');

function af_adaptivethemeframework_signature_markup(string $html,string $pid,?string $frame=null,bool $open=false): string
{
    if (!$open && (trim($html)==='' || trim(strip_tags($html))==='' && !preg_match('~<(?:img|svg|video|audio|iframe|object|hr|table)\b~i',$html))) return '';
    $frame ??= af_atf_component_frame('post-signature');
    static $instance=0;
    $id='atf-signature-'.preg_replace('/[^a-zA-Z0-9_-]/','-',$pid).'-'.(++$instance);
    $surface = function_exists('af_atf_surface_attributes')
        ? af_atf_surface_attributes('mybb.postbit.signature',defined('IN_XMLHTTP') ? 'fragment' : 'document') : '';
    return '<details'.($open?' open':'').' class="atf-post__signature-spoiler" data-atf-signature'.$surface.'>'
        .'<summary class="atf-post__signature-toggle" aria-controls="'.$id.'">'
        .'<span class="atf-post__divider atf-post__signature-separator" aria-hidden="true">'.af_atf_component_frame('signature-divider').'</span>'
        .'<span class="atf-post__signature-label">Подпись</span>'
        .'<span class="atf-post__signature-arrow" aria-hidden="true"></span></summary>'
        .'<div class="atf-post__signature-content" id="'.$id.'">'
        .'<div class="atf-post__signature-frame">'.$frame
        .'<div class="atf-post__signature">'.$html.'</div></div></div></details>';
}

function af_adaptivethemeframework_gothic_frame(): string {
    return '<span class="atf-gothic-frame" aria-hidden="true">'
        . '<i class="atf-gothic-corner atf-gothic-corner--tl"></i><i class="atf-gothic-corner atf-gothic-corner--tr"></i>'
        . '<i class="atf-gothic-corner atf-gothic-corner--bl"></i><i class="atf-gothic-corner atf-gothic-corner--br"></i></span>';
}

function af_adaptivethemeframework_signature_surface(string $html,string $id,int $uid,bool $open=false): string
{
    $markup=af_adaptivethemeframework_signature_markup($html,$id,null,$open);
    if ($markup==='') return '';
    $element=function_exists('af_adaptivethemeframework_post_element')?af_adaptivethemeframework_post_element($uid):'';
    return '<div class="atf-signature-surface af-aa-signature-user-'.(int)$uid.'" data-element="'.htmlspecialchars_uni($element).'">'.$markup.'</div>';
}
