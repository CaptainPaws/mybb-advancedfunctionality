<?php
/** Surface adapters for the shared studio/schema/compiler. Layout and mechanics stay with their owners. */
if (!defined('IN_MYBB')) die('No direct access');

function af_aa_studio_surface_registry(): array
{
    static $registry;
    if ($registry!==null) return $registry;
    $background=['background_color','gradient_color','gradient_angle','background_opacity','darkening','background_position','background_size','background_media_id'];
    $background=array_merge($background,['overlay_mode','overlay_intensity','background_repeat']);
    $legacy=array_values(array_diff(array_keys(af_aa_studio_fields()),array_keys(af_aa_postbit_fields())));
    $type=['text_color','font_family','font_weight','font_size','line_height','letter_spacing'];
    $frame=['border_color','border_width','radius','shadow','glow_color','glow_intensity','decorative_line'];
    $panel=array_merge($background,$frame);
    $interactive=array_merge($type,['hover_color','hover_background_color','hover_border_color']);
    $entry=static fn($ru,$en,$selector,$editable,$previous=[])=>[
        'label'=>af_aa_studio_text($ru,$en),'selector'=>$selector,'editable_fields'=>$editable,
        'fields'=>array_values(array_unique(array_merge($editable,$previous))),
    ];
    $equipmentPaint=['background_color','gradient_color','gradient_angle','background_opacity',
        'border_color','radius','shadow','glow_color','glow_intensity'];
    $equipmentButton=array_merge($type,['background_color','background_opacity','border_color','radius',
        'glow_color','glow_intensity','hover_color','hover_background_color','hover_border_color']);
    $ready=':not(:where(:disabled,[aria-disabled="true"],[aria-busy="true"],[aria-busy="true"] *,[inert] *,.is-disabled,.is-loading,.is-pending,.is-reserved,.is-locked,.is-active-weapon))';
    $equipmentZone=static fn($ru,$en,$selector,$fields,$extra=[])=>$entry($ru,$en,$selector,$fields)
        +$extra+['equipment_zone'=>true,'requires_inventory'=>true];
    return $registry=[
        'postbit'=>af_aa_postbit_surface(),
        'profile'=>['purpose'=>'appearance_profile_bg','css'=>['adaptivethemeframework/assets/surfaces/profile.css','adaptivethemeframework/assets/surfaces/signature.css','advancedprofileui/assets/advancedprofileui.css'],'canvas'=>true,'components'=>[
            'page'=>$entry('Фон профиля','Profile background','',$background),
            'hero'=>$entry('Верхняя панель','Hero','.atf-profile__hero',$panel,$legacy),
            'banner'=>$entry('Баннер','Banner','.atf-profile-hero',array_merge($panel,['accent_color','icon_color']),$legacy),
            'avatar'=>$entry('Рамка аватара','Avatar frame','.atf-profile-hero__avatar',$frame),
            'headings'=>$entry('Имя и заголовки','Name and headings',':is(.atf-profile-hero__name,.atf-profile-signature__title)',$type,$legacy),
            'metadata'=>$entry('Второстепенный текст','Secondary text',':is(.atf-profile-hero__meta,.atf-profile-hero__rank,.atf-profile-native__label)',$type),
            'navigation'=>$entry('Навигация','Navigation','.atf-profile-nav',$panel,$legacy),
            'tabs'=>$entry('Вкладки','Tabs','.atf-profile-nav__item',$interactive),
            'cards'=>$entry('Карточки','Cards',':is(.atf-profile__panel:not([data-panel="sheet"]),.atf-profile-native,.atf-profile-signature)',$panel,$legacy),
            'card_headings'=>$entry('Заголовки карточек','Card headings',':is(.atf-profile__panel:not([data-panel="sheet"]) h2,.atf-profile-native h2,.atf-profile-native__label)',$type),
            'infobox'=>$entry('Инфобокс и панели','Infobox and panels',':is(.af-apui-character-infobox,.atf-profile-native)',$panel,$legacy),
            'fields'=>$entry('Профильные данные','Profile fields',':is(.atf-profile-native__value,.af-apui-character-row dd)',array_merge($type,['link_color'])),
            'stats'=>$entry('Статистика','Statistics',':is(.atf-profile-stat,.af-apui-profile-stat)',array_merge($type,['icon_color','value_color'])),
            'signature'=>$entry('Подпись','Signature',':is(.atf-profile-signature__body:not(:has(.atf-post__signature)),.atf-profile-signature__body .atf-post__signature)',array_merge($panel,$type,['link_color','heading_color'])),
        ]],
        'sheet'=>['purpose'=>'appearance_sheet_bg','css'=>['charactersheets/assets/charactersheets.css'],'canvas'=>true,'components'=>[
            'page'=>$entry('Фон листа','Sheet background','',$background),
            'hero'=>$entry('Верхняя панель','Summary',':is(.af-cs-summary,.af-cs-arpg-top__right)',$panel,$legacy),
            'portrait'=>$entry('Рамка портрета','Portrait frame','.af-cs-portrait',$frame),
            'panels'=>$entry('Панели','Panels',':is(.af-cs-section,.af-cs-panel,.af-cs-tab,.af-cs-arpg-panel)',$panel,$legacy),
            'text'=>$entry('Текст','Text',':is(.af-cs-tab,.af-cs-summary,.af-cs-arpg-top__right)',['font_family','font_size','line_height'],$legacy),
            'headings'=>$entry('Имя и заголовки','Name and headings',':is(h1,h2,h3,.af-cs-section-title,.af-cs-name-ru__main)',$type,$legacy),
            'attributes'=>$entry('Характеристики','Attributes',':is(.af-cs-attrs,.af-cs-arpg-panel--stats)',$panel),
            'tabs'=>$entry('Вкладки','Tabs','.af-cs-tabs__nav button:not(:disabled)',$interactive),
            'resources'=>$entry('Панель ресурсов','Resources',':is(.af-cs-stats,.af-cs-arpg-wallet)',$frame),
            'abilities'=>$entry('Способности','Abilities',':is(.af-cs-abilities,[data-afcs-tab-content="arpg-abilities"])',$panel),
            'talents'=>$entry('Таланты','Talents',':is(.af-cs-feats,[data-afcs-tab-content="arpg-talents"])',$panel),
            'equipment'=>$entry('Экипировка','Equipment',':is(.af-cs-equipment-wrap,[data-afcs-tab-content="arpg-equipment"])',$panel),
            'inventory'=>$entry('Карточка инвентаря в листе','Sheet inventory card','.af-cs-equipment-item-card',$frame),
            'equipment_slots'=>$entry('Слоты экипировки','Equipment slots',
                '.af-cs-slot--equipment:not(.is-active-weapon,:disabled,[aria-disabled="true"])',
                ['radius','shadow','hover_border_color']),
            'actions'=>$entry('Кнопки верхней панели','Summary buttons','.af-cs-header-actions :is(a,button:not(:disabled))',
                ['hover_border_color','hover_background_color','border_color','radius']),
            'equipment_editor'=>$equipmentZone('Окно экипировки','Equipment editor',
                ':is(.af-cs-equipment-ui,.af-cs-equipment-edit-section,.af-cs-arpg-equipment)',
                array_merge($equipmentPaint,['heading_color','decorative_line']),
                ['heading_selector'=>':is(.af-cs-panel-title,.af-cs-arpg-equip-head h2)']),
            'equipment_info'=>$equipmentZone('Информация о предмете','Item information',
                ':is(.af-cs-equipment-info-preview,.af-cs-arpg-equip-card__face--back)',
                array_merge($equipmentPaint,$type,['heading_color']),
                ['heading_selector'=>':is(.af-cs-augment-preview__title,h4)',
                    'text_selector'=>':is(.af-cs-augment-preview__desc,.af-cs-arpg-equip-card__desc > p)']),
            'equipment_items'=>$equipmentZone('Панель выбора снаряжения','Equipment selection panel',
                ':is(.af-cs-equipment-available-block,.af-cs-arpg-equip-grid,.af-cs-arpg-equip-card__face--front)',$equipmentPaint),
            'equipment_filters'=>$equipmentZone('Фильтры экипировки','Equipment filters',
                '.af-cs-equipment-filters button:not(.is-active,[aria-pressed="true"])'.$ready,$equipmentButton,['button'=>true]),
            'equipment_controls'=>$equipmentZone('Управление экипировкой','Equipment controls',
                ':is(button[data-afcs-equipment-edit-toggle]:not(.is-active,[aria-pressed="true"]),
                    .af-cs-equipment-edit-actions button,
                    .af-cs-equipment-info-preview button:is([data-afcs-equipment-equip],[data-afcs-equipment-unequip]),
                    button.af-cs-arpg-equip-card__info)'.$ready,$equipmentButton,['button'=>true]),
            'combat_actions'=>$equipmentZone('Боевые кнопки · выбор оружия','Combat controls · weapon selection',
                '.af-cs-equipment-info-preview button[data-afcs-equipment-set-active-weapon]'.$ready,$equipmentButton,
                ['button'=>true]),
            'equipment_popover'=>$equipmentZone('Подсказка аугментации','Augmentation popover',
                '[data-afcs-augmentation-popover].af-cs-augment-popover',
                array_merge($equipmentPaint,['heading_color']),['requires_inventory'=>false,'heading_selector'=>'.af-cs-equip-popover__head strong']),
            'equipment_dialog'=>$equipmentZone('Окно быстрого слота','Quick-slot dialog',
                '.af-inv-support-modal__dialog',array_merge($equipmentPaint,['heading_color']),
                ['inventory_embed'=>true,'heading_selector'=>'.af-inv-support-modal__header > strong']),
            'links'=>$entry('Ссылки в описании','Description links','[data-afcs-main-refresh] p a',$interactive),
        ]],
        'theme'=>['purpose'=>'appearance_theme_bg','css'=>['adaptivethemeframework/assets/surfaces/forum.css','adaptivethemeframework/assets/surfaces/index.css','adaptivethemeframework/assets/surfaces/navigation.css'],'canvas'=>false,'components'=>[
            'page'=>$entry('Фон интерфейса','Interface background','',$background),
            'cards'=>$entry('Карточки форума','Forum cards',':is(.atf-forum-category,.atf-forum-card,.atf-forum-row,.atf-thread-row)',$panel,$legacy),
            'categories'=>$entry('Категории форума','Forum categories','.atf-forum-category__header',$panel),
            'topics'=>$entry('Строки тем','Topic rows','.atf-topic-card',$panel),
            'navigation'=>$entry('Панели навигации','Navigation panels',':is(.atf-breadcrumbs,.atf-forumdisplay__toolbar,.atf-topic-list__actions,.atf-pagination,.pagination)',$panel,$legacy),
            'breadcrumbs'=>$entry('Хлебные крошки','Breadcrumbs','.atf-breadcrumbs a',$interactive),
            'pagination'=>$entry('Страницы','Pagination',':is(.atf-pagination,.pagination) :is(a,.pagination_current)',$interactive),
            'headings'=>$entry('Заголовки','Headings',':is(.atf-forum-category__title,.atf-forum-card__title,.atf-forum-row__title,.atf-topic-card__title)',$type,$legacy),
            'links'=>$entry('Ссылки в заголовках','Title links',':is(.atf-forum-category__title a,.atf-forum-card__title a,.atf-forum-row__title a,.atf-topic-card__title a)',$interactive),
            'buttons'=>$entry('Кнопки списка тем','Topic list buttons',':is(.atf-forumdisplay__toolbar,.atf-topic-list__actions,.atf-topic-list__forum-actions) :is(a,button:not(:disabled))',$interactive),
        ]],
    ];
}

/** Availability never changes the typed allow-list or the stored preset. */
function af_aa_sheet_inventory_available(): bool
{
    return function_exists('af_is_addon_enabled') && af_is_addon_enabled('advancedinventory')
        && function_exists('af_advancedinventory_build_equipment_fragment');
}

function af_aa_studio_root(int $uid,string $target,bool $preview=false): string
{
    $prefix=$preview?'#aa-studio-preview ':'';
    return $prefix.match($target){
        'postbit'=>'.atf-post.af-aa-postbit-user-'.$uid,
        'profile'=>'.atf-profile.af-aa-profile-user-'.$uid,
        'sheet'=>'.af-cs-page[data-af-apui-owner-uid="'.$uid.'"]',
        'theme'=>$preview?'.aa-theme-preview':'body.atf-active.af-aa-theme-viewer-'.$uid.':not([data-af-layout="content-only"])',
        default=>throw new AF_AA_PersonalException('Unknown surface.',422),
    };
}

function af_aa_surface_settings(int $uid,string $target): ?array
{
    if (!af_aa_is_enabled() || !af_aa_viewer_allows_personal($uid)) return null;
    $row=af_aa_personal_active_row($uid,$target);if (!$row) return $target==='postbit'?[]:null;
    try{return af_aa_policy_settings($uid,$target,af_aa_personal_decode($row['settings_json'],$uid,true,false,true,$target));}
    catch(AF_AA_PersonalException $e){return null;}
}

function af_aa_surface_effect_config(int $uid,string $target,array $settings): array
{
    $config=af_aa_studio_canvas($uid,$settings,$target);
    $viewer = function_exists('af_atf_viewer_policy') ? af_atf_viewer_policy() : null;
    if ($config && $viewer !== null) {
        require_once AF_ADDONS.'adaptivethemeframework/src/Contracts/RuntimeV1.php';
        $surface = $target === 'sheet' ? 'character-sheet' : $target;
        if (\ATF\Contracts\RuntimeV1::publishedPolicy('element',$surface)) {
            $budget = \ATF\Contracts\RuntimeV1::elementPolicy($surface,$viewer['motion'])['effectBudget'];
            if ($budget === 0) $config = [];
            foreach (['intensity','density'] as $key) {
                if (isset($config[$key])) $config[$key] = min($config[$key],$budget);
            }
        }
    }
    return $config;
}

function af_aa_surface_effect_block(int $uid,string $target,array $settings): string
{
    $config=af_aa_surface_effect_config($uid,$target,$settings);
    if (!$config) return '';
    return '<script type="application/json" data-af-appearance-surface-effects-config>'
        .json_encode($config,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script>';
}

/** CharacterSheets calls this after its permission-checked renderer, including AJAX/lazy fragments. */
function af_aa_surface_fragment(string $html,int $uid,string $target): string
{
    if ($target!=='sheet' || $uid<1 || $html==='') return $html;
    $settings=af_aa_surface_settings($uid,$target);if ($settings===null) return $html;
    if (function_exists('ag_preload_media_ids')) ag_preload_media_ids(af_aa_personal_media_ids($settings));
    $css=af_aa_personal_compile_css($uid,$settings,false,$target);
    static $fontsDelivered=false;
    $fonts='';
    if (!$fontsDelivered && str_contains($css,'--aa-font-family:"')) {
        $fonts=af_aa_studio_fonts_link();
        $fontsDelivered=$fonts!=='';
    }
    $payload=$fonts.'<style data-aa-surface="sheet-'.$uid.'">'.$css.'</style>'.af_aa_surface_effect_block($uid,$target,$settings);
    return preg_replace_callback('~<div\b[^>]*\bclass=["\'][^"\']*\baf-cs-page\b[^"\']*["\'][^>]*>~i',
        static fn($m)=>$m[0].$payload,$html,1);
}

/** Profile belongs to the viewed owner; UI theme belongs exclusively to this request's viewer. */
function af_aa_surfaces_pre_output(string &$page): void
{
    global $memprofile;
    if (!af_aa_is_enabled() || defined('IN_ADMINCP') || af_aa_is_preview_script() || !str_contains($page,'</head>')) return;
    if (function_exists('af_frontend_asset_allowed') && !af_frontend_asset_allowed(AF_AA_ID,'runtime_css',null,['has_appearance_runtime'=>true])) return;
    $css='';$profileUid=(int)($memprofile['uid']??0);
    if (defined('THIS_SCRIPT') && THIS_SCRIPT==='member.php' && $profileUid>0) {
        $s=af_aa_surface_settings($profileUid,'profile');
        if ($s!==null) {
            $css.=af_aa_personal_compile_css($profileUid,$s,false,'profile');
            $payload=af_aa_surface_effect_block($profileUid,'profile',$s);
            $page=preg_replace_callback('~<main\b[^>]*\bdata-profile-uid=["\']'.$profileUid.'["\'][^>]*>~i',static fn($m)=>$m[0].$payload,$page,1);
        }
    }
    if ($css!=='') {
        $fonts=!str_contains($page,'data-aa-local-fonts') && str_contains($css,'--aa-font-family:') ? af_aa_studio_fonts_link() : '';
        $page=str_replace('</head>',$fonts.'<style data-aa-personal-surfaces>'.$css.'</style></head>',$page);
    }
}

/** Wait for ATF to finish promoting native shells and adding its background layer. */
function af_aa_theme_pre_output(string &$page): void
{
    global $mybb;
    if (!af_aa_is_enabled() || defined('IN_ADMINCP') || af_aa_is_preview_script() || !str_contains($page,'</head>')
        || !preg_match('~<body\b[^>]*class=["\'][^"\']*\batf-active\b~i',$page)) return;
    if (function_exists('af_frontend_asset_allowed') && !af_frontend_asset_allowed(AF_AA_ID,'runtime_css',null,['has_appearance_runtime'=>true])) return;
    $uid=(int)($mybb->user['uid']??0);
    $settings=$uid>0?af_aa_surface_settings($uid,'theme'):null;
    if ($settings===null) return;
    $themePolicy=af_aa_atf_scope('theme',$uid,true);
    $class='af-aa-theme-viewer-'.$uid;
    $page=preg_replace_callback('~<body\b[^>]*>~i',static function($m)use($class,$themePolicy){
        $tag=$m[0];
        if (str_contains($tag,$class)) return $tag;
        $tag=af_aa_add_class_to_opening_tag($tag,$class);
        if (empty($themePolicy['rule'])) return $tag;
        return \ATF\Contracts\RuntimeV1::decoratePolicy($tag,'personal','theme',$themePolicy['rule'],
            $themePolicy['personalMotion'],$themePolicy['appearance']);
    },$page,1);
    $css=af_aa_personal_compile_css($uid,$settings,false,'theme');
    if ($css==='') return;
    $fonts=!str_contains($page,'data-aa-local-fonts') && str_contains($css,'--aa-font-family:')?af_aa_studio_fonts_link():'';
    $page=str_replace('</head>',$fonts.'<style data-aa-personal-theme>'.$css.'</style></head>',$page);
}

/** Server templates only, inert fixture data; never evaluate user input or load a real sheet calculator. */
function af_aa_studio_template_fragment(string $path,array $values,bool $embedded = true): string
{
    $source=(string)file_get_contents(AF_ADDONS.$path);
    $source=preg_replace_callback('/\{\$([a-zA-Z_][a-zA-Z0-9_]*)(?:\[\'([^\']+)\'\])?(?:\[\'([^\']+)\'\])?\}/',static function($m)use($values){
        $value=$values[$m[1]]??'';foreach(array_slice($m,2) as $key)$value=is_array($value)?($value[$key]??''):'';
        return is_scalar($value)?(string)$value:'';
    },$source);
    if (!$embedded) {
        $source=preg_replace_callback('/\{\$lang->([a-zA-Z0-9_]+)\}/',static fn($m)=>
            htmlspecialchars_uni((string)($values['language'][$m[1]]??'')),$source);
    }
    $source=preg_replace('/\{\$[^}]+\}/','',$source);
    $source=preg_replace('~<script\b[^>]*>.*?</script>~is','',$source);
    // Preview uses the actual main component without duplicating html/head/body/document IDs.
    if (preg_match('~<main\b.*?</main>~is',$source,$m)) $source=$m[0];
    if (!$embedded) return $source;
    // This component is embedded in the workshop's own shell.
    $source=preg_replace_callback('~\bclass=(["\'])([^"\']*)\1~i',static function($m){
        $classes=preg_split('/\s+/',trim($m[2]))?:[];
        if (!in_array('atf-page-shell',$classes,true)) return $m[0];
        $classes=array_values(array_diff($classes,['pun','atf-page-shell']));
        return 'class='.$m[1].implode(' ',$classes).$m[1];
    },$source);
    return $source;
}

function af_aa_studio_surface_preview_markup(int $uid,string $target,string $variant='dnd'): string
{
    if ($target==='postbit') return af_aa_studio_preview_markup($uid);
    $user=get_user($uid);$name=htmlspecialchars_uni($user['username']??'Персонаж');
    $element=function_exists('af_adaptivethemeframework_post_element')?af_adaptivethemeframework_post_element($uid):'';
    if ($target==='profile') {
        if (!function_exists('af_apui_render_atf_profile_hero') || !function_exists('af_adaptivethemeframework_render_profile_main'))
            throw new AF_AA_PersonalException('Activate ATF and AdvancedProfileUI first.',503);
        $context=['uid'=>$uid,'username'=>$name,'appearance'=>['uid_class'=>'af-aa-profile-user-'.$uid],
            'owner_uid'=>$uid,'identity'=>['formattedname'=>$name,'usertitle'=>'Путешественник','memregdate'=>'01.01.2025','memlastvisitdate'=>'Сегодня','timeonline'=>'12 часов'],
            'member'=>['postnum'=>128,'threadnum'=>12,'reputation'=>24],
            'avatars'=>['primary_avatar'=>rtrim((string)($GLOBALS['mybb']->settings['bburl']??''),'/').'/images/default_avatar.png'],
            'native'=>['signature'=>'<p>'.af_aa_studio_text('История продолжается…','The story continues…').'</p>',
                'profilefields'=>'<tr><td>'.af_aa_studio_text('Мир','World').'</td><td>Warp</td></tr>'],
            'approved_character_payload'=>['fields'=>['character_name_ru'=>['html'=>$name]]],
            'sections'=>['info'=>'Preview']];
        if (function_exists('af_asb_published_html') && ($signature=af_asb_published_html($uid,(string)($user['signature']??'')))!=='') {
            $context['native']['signature']=$signature;
        }
        $values=['memprofile'=>['uid'=>$uid],'atf_profile_context'=>['appearance'=>['uid_class'=>'af-aa-profile-user-'.$uid,'element_theme_key'=>htmlspecialchars_uni($element)]],
            'atf_profile_hero'=>af_apui_render_atf_profile_hero($context,true),'atf_profile_navigation'=>af_apui_render_atf_profile_navigation($context),
            'atf_profile_before_content'=>function_exists('af_apui_render_profile_character_workspace')?af_apui_render_profile_character_workspace($context,true):'',
            'atf_profile_main'=>af_adaptivethemeframework_render_profile_main($context)];
        return af_aa_studio_inert_markup(af_aa_studio_template_fragment('adaptivethemeframework/templates/member_profile.html',$values));
    }
    if ($target==='sheet') {
        $block=static fn($file,$values)=>af_aa_studio_template_fragment('charactersheets/templates/blocks/'.$file.'.html',$values);
        $description='<p>'.af_aa_studio_text('Пример описания','Sample description').' · <a href="#">'.af_aa_studio_text('ссылка','link').'</a></p>';
        $values=[
            'sheet_owner_uid'=>$uid,'sheet_element_theme_key'=>htmlspecialchars_uni($element),'sheet_title'=>$name,'sheet_name_ru'=>$name,
            'sheet_mode_attr'=>$variant,'sheet_id'=>0,'sheet_portrait_url'=>rtrim((string)($GLOBALS['mybb']->settings['bburl']??''),'/').'/images/default_avatar.png',
            'sheet_level_value'=>'5','sheet_info_table_html'=>'<tr><td>XP</td><td>120</td></tr>',
            'sheet_header_actions_html'=>'<a class="button" href="#">'.af_aa_studio_text('Действия','Actions').'</a>',
            'sheet_attributes_html'=>$block('attributes',[]).$block('stats_bars',['stats_html'=>'<p>HP 12 / 18</p>']),
            'sheet_mechanics_title'=>af_aa_studio_text('Особенности','Features'),'sheet_mechanics_html'=>$description.$block('feats',['feats_html'=>'<p>'.af_aa_studio_text('Пример таланта','Sample feat').'</p>']),
        ];
        if ($variant==='arpg') {
            $values['sheet_arpg_identity_block_html']=$block('arpg_identity',$values+['sheet_level_percent'=>45,'sheet_arpg_wallet_credits'=>120,'sheet_arpg_wallet_tokens'=>2]);
            $values['sheet_arpg_stats_block_html']=$block('arpg_stats_panel',['sheet_arpg_stats_panel_html'=>'<p>HP 12 / 18</p>']);
            $values['sheet_arpg_description_block_html']=$description;
        }
        $path=$variant==='arpg'?'charactersheet_inner_arpg':'charactersheet_inner';
        $html=af_aa_studio_template_fragment('charactersheets/templates/'.$path.'.html',$values);
        require_once __DIR__.'/sheet_preview.php';
        $samples=af_aa_studio_sheet_equipment_preview($uid,$variant);
        foreach (['abilities'=>'abilities','arpg-abilities'=>'abilities','arpg-talents'=>'feats'] as $tab=>$file) {
            $samples[$tab]=$block($file,[$file.'_html'=>$description]);
        }
        foreach ($samples as $tab=>$sample) {
            $html=preg_replace_callback('~(<div\b[^>]*data-afcs-tab-content="'.$tab.'"[^>]*>)(?=\s*</div>)~',
                static fn($m)=>$m[1].$sample,$html);
        }
        return preg_replace('~\sdata-afcs-(?:sheet(?:-id)?|lazy)(?==|\s|>)(?:="[^"]*")?~i','',af_aa_studio_inert_markup($html));
    }
    if ($target==='theme') {
        $forum=['fid'=>0,'name'=>af_aa_studio_text('Истории миров','Stories of worlds'),'description'=>af_aa_studio_text('Пример интерфейса форума','Sample forum')];
        $category=af_aa_studio_template_fragment('adaptivethemeframework/templates/forumbit_depth1_cat.html',[
            'forum'=>$forum,'forum_url'=>'#','sub_forums'=>af_aa_studio_template_fragment('adaptivethemeframework/templates/forumbit_depth2_forum.html',[
                'forum'=>$forum,'forum_url'=>'#','threads'=>'12','posts'=>'128'])]);
        $dir='adaptivethemeframework/templates/';
        $main=af_aa_studio_template_fragment($dir.'index.html',['forums'=>$category]);
        $language=['thread'=>af_aa_studio_text('Тема','Topic'),'replies'=>af_aa_studio_text('Ответы','Replies'),'views'=>af_aa_studio_text('Просмотры','Views'),
            'markforum_read'=>af_aa_studio_text('Отметить прочитанным','Mark as read')];
        $row=af_aa_studio_template_fragment($dir.'forumdisplay_thread.html',[
            'thread'=>['tid'=>0,'threadlink'=>'#','subject'=>af_aa_studio_text('История продолжается','The story continues'),'replies'=>12,'views'=>128],
            'language'=>$language,
        ],false);
        $topics=af_aa_studio_template_fragment($dir.'forumdisplay_threadlist.html',[
            'threads'=>$row,'sorturl'=>'#','language'=>$language,
            'multipage'=>'<div class="pagination"><span class="pagination_current">1</span> <a class="pagination_page" href="#">2</a></div>',
        ],false);
        $crumb=af_aa_studio_template_fragment($dir.'nav_bit.html',['navbit'=>['url'=>'#','name'=>af_aa_studio_text('Форум','Forum')]]);
        $nav=af_aa_studio_template_fragment($dir.'nav.html',['nav'=>$crumb]);
        return '<div class="aa-theme-preview">'.$nav.$main.$topics.'</div>';
    }
    throw new AF_AA_PersonalException('Unknown target.',422);
}
