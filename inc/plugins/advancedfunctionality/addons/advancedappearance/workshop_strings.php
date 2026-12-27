<?php
if (!defined('IN_MYBB')) die('No direct access');

$ui=[
    'title'=>['Мастерская оформления','Appearance Studio'],
    'catalog'=>['Каталог магазина','Shop catalog'],
    'categories'=>['Категории оформления','Appearance categories'],
    'presets'=>['Пресеты и слоты','Presets and slots'],
    'back'=>['← Все пресеты','← All presets'],
    'editor'=>['Конструктор','Editor'],
    'controls'=>['Настройки','Settings'],
    'preview'=>['Предпросмотр','Preview'],
    'general'=>['Общее','General'],
    'name'=>['Название','Name'],
    'description'=>['Описание','Description'],
    'copy'=>['Дублировать пресет','Duplicate preset'],
    'component'=>['Редактируемая область','Editable area'],
    'canvas'=>['Эффекты ElementTheme','ElementTheme effects'],
    'canvas_preset'=>['Пресет эффекта','Effect preset'],
    'save'=>['Сохранить','Save'],
    'draft'=>['Сохранить черновик','Save draft'],
    'reset'=>['Сбросить изменения','Revert changes'],
    'restore'=>['Восстановить локальную копию','Restore local copy'],
    'preview_help'=>['Выберите область в предпросмотре или в списке настроек.','Select an area in the preview or from the settings list.'],
    'noscript'=>['Для конструктора включите JavaScript.','Enable JavaScript to use the editor.'],
    'sheet_model'=>['Модель листа','Sheet model'],
];
$states=[
    'available'=>['Доступно','Available'],
    'disabled'=>['Отключено в ACP','Disabled in the Admin CP'],
    'provider'=>['Требуется активный аддон','Requires an active add-on'],
    'schema'=>['Требуется обновление AdvancedAppearance в ACP','Update AdvancedAppearance in the Admin CP'],
    'limited'=>['Некоторые параметры ограничены ATF','Some settings are restricted by ATF'],
    'policy'=>['Ограничено политикой ATF','Restricted by ATF policy'],
];
$targets=[
    'postbit'=>['Постбит','Postbit'], 'profile'=>['Профиль','Profile'],
    'sheet'=>['Лист персонажа','Character sheet'], 'theme'=>['Тема интерфейса','Interface theme'],
];
$english=af_aa_studio_english();
$pick=static fn(array $pair)=>$pair[$english?1:0];
return array_map($pick,$ui)+[
    'states'=>array_map($pick,$states),
    'targets'=>array_map($pick,$targets),
    'components'=>$english && $target==='postbit'?[
        'decoration'=>'Decorative accents','topbar'=>'Top bar','sidebar'=>'Sidebar','message_background'=>'Message background',
        'primary_avatar'=>'Primary avatar','secondary_avatar'=>'Secondary avatar','buttons'=>'Buttons','character_name'=>'Character name',
        'message'=>'Message','metadata'=>'Metadata','statistics'=>'Statistics','plaque'=>'Character badge','plaque_icon'=>'Badge image',
        'plaque_title'=>'Badge title','plaque_subtitle'=>'Badge subtitle','signature_title'=>'Signature title',
        'signature_subtitle'=>'Signature subtitle','signature_quote'=>'Signature quote','signature_buttons'=>'Signature links',
        'signature'=>'Signature','profile_fields'=>'Profile fields','user_status'=>'User title',
    ]:[],
    'client'=>['english'=>$english],
];
