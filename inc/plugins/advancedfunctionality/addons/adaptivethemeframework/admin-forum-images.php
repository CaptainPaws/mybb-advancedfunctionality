<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

require_once __DIR__.'/adaptivethemeframework.php';
require_once __DIR__.'/background-upload.php';

/** Resource selection uses known records, never a submitted file path. */
function af_atf_forum_image_resources(): array
{
    global $mybb, $cache;
    $resources = [];
    foreach (af_atf_background_library($mybb->settings)['records'] as $id => $record) {
        if (af_atf_background_file($record['image'])) $resources['global-'.$id] = $record;
    }
    $forums = $cache->read('forums');
    foreach ((array)$forums as $id => $forum) {
        $record = af_atf_forum_image_decode((string)($forum['af_atf_card_image'] ?? ''));
        if (!af_atf_background_file($record['image'])) continue;
        $record['label'] = (string)$forum['name'];
        $resources['forum-'.(int)$id] = $record;
    }
    return $resources;
}

function af_atf_forum_image_admin_prepare(): void
{
    global $plugins, $db, $forum_data, $mybb, $errors;
    if (($forum_data['type'] ?? '') !== 'f') return;

    $plugins->add_hook('admin_form_output_submit_wrapper', 'af_atf_forum_image_admin_section', 90);
    $available = $db->field_exists('af_atf_card_image', 'forums');
    $raw = (string)($forum_data['af_atf_card_image'] ?? '');
    $record = af_atf_forum_image_decode($raw);
    $state = [
        'forum'=>$forum_data, 'raw'=>$raw, 'record'=>$record, 'available'=>$available,
        'selection'=>'', 'remove'=>false, 'resources'=>$available ? af_atf_forum_image_resources() : [],
    ];
    $GLOBALS['af_atf_forum_image_editor'] = $state;
    if (!$available || $mybb->request_method !== 'post' || $mybb->get_input('atf_forum_image_form') !== '1') return;
    if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
        $errors[] = 'Сессия устарела. Обновите страницу и повторите сохранение.';
        return;
    }
    if (!hash_equals(hash('sha256', $raw), $mybb->get_input('atf_forum_image_revision'))) {
        $errors[] = 'Изображение форума было изменено. Обновите страницу перед сохранением.';
        return;
    }

    $input = $mybb->get_input('atf_forum_image_effects', MyBB::INPUT_ARRAY);
    foreach (['shade','tint'] as $key) {
        if ($mybb->get_input('atf_forum_inherit_'.$key) === '1') $input[$key] = '';
    }
    $effects = af_atf_forum_image_effects($input, true);
    if ($effects === null) {
        $errors[] = 'Проверьте допустимые диапазоны параметров изображения.';
        return;
    }
    $selection = $mybb->get_input('atf_forum_image_resource');
    $remove = $mybb->get_input('atf_forum_image_remove') === '1';
    $record['effects'] = $effects;
    $record['enabled'] = $mybb->get_input('atf_forum_image_enabled') === '1';
    $GLOBALS['af_atf_forum_image_editor'] = array_replace($state, ['record'=>$record,'remove'=>$remove,'selection'=>$selection]);
    $upload = $_FILES['atf_background_file'] ?? [];
    $files = [];
    if ($remove) {
        $record = array_replace($record, ['image'=>'','thumbnail'=>'','original'=>'','cleared'=>true]);
    } elseif (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $files = af_atf_background_upload($upload, true);
        } catch (RuntimeException $error) {
            $errors[] = $error->getMessage();
            return;
        }
        $record = array_replace($record, $files, ['cleared'=>false]);
    } elseif ($selection !== '') {
        $resource = $state['resources'][$selection] ?? null;
        if (!$resource) {
            $errors[] = 'Выбранное изображение больше недоступно.';
            return;
        }
        $record = array_replace($record, array_intersect_key($resource, array_flip(['image','thumbnail','original'])), ['cleared'=>false]);
    }

    if ($record === $state['record']) return;
    if (strlen(json_encode($record, JSON_UNESCAPED_SLASHES)) > 2048) {
        af_atf_background_discard_upload($files);
        $errors[] = 'Путь к выбранному ресурсу слишком длинный.';
        return;
    }
    $GLOBALS['af_atf_forum_image_pending'] = [
        'fid'=>(int)$forum_data['fid'], 'raw'=>$raw, 'record'=>$record, 'committed'=>false,
    ];
    if ($files) register_shutdown_function(static function () use ($files): void {
        if (empty($GLOBALS['af_atf_forum_image_pending']['committed'])) af_atf_background_discard_upload($files);
    });
    $plugins->add_hook('admin_forum_management_edit_commit', 'af_atf_forum_image_admin_commit', 100);
}

function af_atf_forum_image_admin_commit(): void
{
    global $db, $cache, $mybb;
    $pending = &$GLOBALS['af_atf_forum_image_pending'];
    $fid = $pending['fid'];
    $raw = $pending['raw'];
    $json = json_encode($pending['record'], JSON_UNESCAPED_SLASHES);
    $db->update_query('forums', ['af_atf_card_image'=>$db->escape_string($json)],
        "fid={$fid} AND af_atf_card_image='".$db->escape_string($raw)."'");
    if (!$db->affected_rows()) {
        log_admin_action($fid, $mybb->get_input('title'));
        flash_message('Параметры форума сохранены, но назначение фона изменилось в другой сессии. Повторите сохранение фона.', 'error');
        admin_redirect('index.php?module=forum-management&action=edit&fid='.$fid);
        return;
    }
    $pending['committed'] = true;
    $cache->update_forums();
}

function af_atf_forum_image_admin_asset(string $file): string
{
    return af_atf_header_escape(af_atf_style_url(
        'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/'.$file
    ).'?v='.AF_ADAPTIVETHEMEFRAMEWORK_VERSION);
}

function af_atf_forum_image_admin_section(array $buttons): array
{
    global $plugins;
    $plugins->remove_hook('admin_form_output_submit_wrapper', 'af_atf_forum_image_admin_section', '', 90);
    $state = $GLOBALS['af_atf_forum_image_editor'];
    if (!$state['available']) {
        echo '<p class="error">Обновите Adaptive Theme Framework, чтобы добавить настройки фона форума.</p>';
        return $buttons;
    }

    $e = 'af_atf_header_escape';
    foreach (['admin.css','ornaments.css','surfaces/index.css'] as $file) {
        echo '<link rel="stylesheet" href="'.af_atf_forum_image_admin_asset($file).'">';
    }
    $fa = 'inc/plugins/advancedfunctionality/addons/advancedfontawesome/assets/font-awesome-6/css/all.min.css';
    if (!function_exists('af_afo_admin_forum_assets') && is_file(MYBB_ROOT.$fa)) {
        echo '<link rel="stylesheet" href="'.$e(af_atf_style_url($fa)).'">';
    }
    foreach (['background-upload.js','forum-image-admin.js'] as $file) {
        echo '<script defer src="'.af_atf_forum_image_admin_asset($file).'"></script>';
    }

    $record = $state['record'];
    $image = af_atf_background_file($record['image']) ? af_atf_style_url($record['image']) : '';
    $thumbnail = af_atf_background_file($record['thumbnail']) ? af_atf_style_url($record['thumbnail']) : $image;
    echo '<fieldset class="tborder atf-acp-card atf-acp atf-acp-forum-image" data-atf-forum-editor data-atf-current-image="'.$e($image).'">'
        .'<legend>Фоновое изображение форума</legend>'
        .'<input type="hidden" name="atf_forum_image_form" value="1">'
        .'<input type="hidden" name="atf_forum_image_revision" value="'.hash('sha256', $state['raw']).'">'
        .'<div class="atf-acp-constructor-grid"><div>';
    if ($thumbnail !== '') echo '<figure><img class="atf-acp-forum-thumb" src="'.$e($thumbnail).'" alt=""><figcaption>Текущее изображение</figcaption></figure>';
    elseif ($record['image'] !== '') echo '<p>Назначенный файл недоступен. Выберите замену.</p>';
    echo '<p><label><input type="checkbox" name="atf_forum_image_enabled" value="1"'
        .($record['enabled'] ? ' checked' : '').'> Показывать изображение</label></p>'
        .af_atf_background_upload_control($record['image'] === '' ? 'Загрузить изображение' : 'Заменить изображение')
        .'<p><label>Из библиотеки или другого форума <select name="atf_forum_image_resource"><option value="">Оставить текущее назначение</option>';
    foreach ($state['resources'] as $id => $resource) {
        $label = (str_starts_with($id, 'global-') ? 'Библиотека · ' : 'Форум · ').$resource['label'];
        echo '<option value="'.$e($id).'" data-image="'.$e(af_atf_style_url($resource['image'])).'"'
            .($id === $state['selection'] ? ' selected' : '').'>'.$e($label).'</option>';
    }
    echo '</select></label></p><p><button class="button" type="button" data-atf-forum-remove hidden>Удалить назначение</button> <label><input type="checkbox" name="atf_forum_image_remove" value="1"'
        .($state['remove'] ? ' checked' : '').'> Удалить назначение при сохранении</label></p>'
        .'<p>Цвет акцента берётся из пользовательского пресета. Затемнение и силу фильтра можно переопределить.</p>';
    foreach (af_atf_forum_image_ranges() as $key => [$label,$min,$max,$default]) {
        $value = $record['effects'][$key];
        echo '<div class="atf-acp-bg-control"><label class="atf-acp-range">'.$label.' <output>'.($value === '' ? 'По пресету' : $value.'%').'</output>'
            .'<input type="range" min="'.$min.'" max="'.$max.'" value="'.($value === '' ? $default : $value).'"'
            .' name="atf_forum_image_effects['.$key.']" data-atf-forum-effect="'.$key.'"></label>';
        if (in_array($key, ['shade','tint'], true)) {
            echo '<label><input type="checkbox" name="atf_forum_inherit_'.$key.'" value="1"'.($value === '' ? ' checked' : '').'> По пресету</label>';
        }
        echo '</div>';
    }
    echo '</div>'.af_atf_forum_image_admin_preview($state, $image).'</div></fieldset>';

    foreach ($buttons as &$button) {
        $button = str_replace('<input type="submit"', '<input type="submit" formenctype="multipart/form-data"', $button);
    }
    unset($button);
    return $buttons;
}

/** Fill the same owned seed used by public forumbits with ACP-safe sample values. */
function af_atf_forum_image_admin_preview(array $state, string $image): string
{
    $e = 'af_atf_header_escape';
    $forum = $state['forum'];
    $rawIcon = trim((string)($forum['af_fa_icon'] ?? ''));
    $hasIcon = preg_match('/^(?:(?:fa-solid|fa-regular|fa-brands|fas|far|fab) )?fa-[a-z0-9-]{1,48}$/D', $rawIcon);
    $icon = $hasIcon && !str_contains($rawIcon, ' ') ? 'fa-solid '.$rawIcon : $rawIcon;
    $frame = 'af_adaptivethemeframework_frame';
    $symbol = 'af_adaptivethemeframework_frame_icon';
    $last = file_get_contents(__DIR__.'/templates/forumbit_depth2_forum_lastpost.html');
    $last = (string)preg_replace_callback('~<atf-forum-avatar\b[^>]*></atf-forum-avatar>~',
        static fn(): string => '<img src="'.$e(af_adaptivethemeframework_default_avatar_url()).'" alt="">', $last);
    $last = strtr($last, [
        '{$lang->forumbit_lastpost}'=>'Последнее сообщение', '{$lastpost_link}'=>'#atf-forum-preview',
        '{$full_lastpost_subject}'=>'', '{$lastpost_subject}'=>$e((string)(($forum['lastpostsubject'] ?? '') ?: 'Последняя тема')),
        '{$lang->by}'=>'Автор', '{$lastpost_profilelink}'=>$e((string)(($forum['lastposter'] ?? '') ?: 'Участник')),
        '{$lastpost_date}'=>!empty($forum['lastpost']) ? $e(my_date('d.m.Y', (int)$forum['lastpost'])) : '',
    ]);
    $art = '<div class="atf-forum-card__art" aria-hidden="true"'
        .($image === '' || !$state['record']['enabled'] ? ' hidden' : '').' style="'
        .$e(af_atf_forum_image_tokens($state['record']['effects'], $image)).'"></div>';
    $card = strtr(file_get_contents(__DIR__.'/templates/forumbit_depth2_forum.html'), [
        '{$forum[\'fid\']}'=> (string)(int)$forum['fid'], '{$forum[\'name\']}'=>$e((string)$forum['name']),
        '{$forum[\'description\']}'=>$e(strip_tags((string)$forum['description'])), '{$forum_url}'=>'#atf-forum-preview',
        '{$lightbulb[\'altonoff\']}'=>'', '{$lightbulb[\'folder\']}'=>'off',
        '{$forum_viewers_text}'=>'', '{$modlist}'=>'', '{$subforums}'=>'',
        '{$threads}'=>(string)(int)$forum['threads'], '{$posts}'=>(string)(int)$forum['posts'],
        '{$unapproved[\'unapproved_threads\']}'=>'', '{$unapproved[\'unapproved_posts\']}'=>'',
        '{$lang->forumbit_threads}'=>'Темы', '{$lang->forumbit_posts}'=>'Сообщения', '{$lastpost}'=>$last,
        '<!--atf-index-card-frame-->'=>$art.$frame('card'),
        '<!--atf-index-forum-icon-->'=>$frame('icon').($hasIcon ? '<i class="'.$e($icon).'"></i>' : $symbol('star')),
        '<!--atf-index-thread-icon-->'=>$symbol('chat'), '<!--atf-index-post-icon-->'=>$symbol('file'),
        '<!--atf-index-lastpost-separator-->'=>$frame('separator'),
    ]);
    $policy = af_atf_style_policy();
    $active = $policy['defaults']['accent'];
    $controls = '<label>Режим карточки <select data-atf-forum-preview-layout><option value="grid">Плиточный</option>'
        .'<option value="full">По ширине</option></select></label><label>Пресет <select data-atf-forum-preview-preset>';
    foreach ($policy['presets'] as $id => $preset) {
        $controls .= '<option data-tokens="'.$e(json_encode($preset['tokens'])).'"'.($id === $active ? ' selected' : '').'>'
            .$e($preset['label']).'</option>';
    }
    return '<section id="atf-forum-preview" class="tborder atf-acp-card atf-acp-preview atf-acp-forum-preview">'
        .'<h3>Предпросмотр карточки</h3><div class="atf-acp-fields">'.$controls.'</select></label></div>'
        .'<div class="atf-index" data-layout="grid" style="'.$e(af_atf_style_tokens($policy['presets'][$active])).'">'
        .af_adaptivethemeframework_frame_library().$card.'</div></section>';
}
