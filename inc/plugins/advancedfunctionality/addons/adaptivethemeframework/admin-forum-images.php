<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

require_once __DIR__.'/background-upload.php';
require_once __DIR__.'/src/Application/StudioText.php';

function af_atf_forum_image_admin_url(int $fid = 0): string
{
    return AF_Admin_Adaptivethemeframework::url('forums', $fid ? ['fid'=>$fid] : []);
}

function af_atf_forum_image_admin_dispatch(): void
{
    global $db, $mybb;
    if (!check_admin_permissions(['module'=>'forum', 'action'=>'management'], false)) {
        echo '<p class="error">Для оформления форумов требуется право управления форумами.</p>';
        return;
    }
    if (!$db->field_exists('af_atf_card_image', 'forums')) {
        echo '<p class="error">Обновите Adaptive Theme Framework через управление аддонами, чтобы подготовить поле оформления форумов.</p>';
        return;
    }

    $forums = [];
    $branches = [];
    $query = $db->simple_select('forums', '*', '', ['order_by'=>'pid, disporder, fid']);
    while ($forum = $db->fetch_array($query)) {
        $fid = (int)$forum['fid'];
        $forums[$fid] = $forum;
        $branches[(int)$forum['pid']][] = $fid;
    }

    $fid = $mybb->get_input('fid', MyBB::INPUT_INT);
    $forum = $forums[$fid] ?? [];
    if (($forum['type'] ?? '') !== 'f') {
        if ($fid || $mybb->request_method === 'post') echo '<p class="error">Выбранный форум недоступен.</p>';
        if (!$forums) echo '<p>Список форумов пуст.</p>';
        else af_atf_forum_image_admin_tree(0, $forums, $branches);
        return;
    }

    $state = [
        'forum'=>$forum, 'raw'=>(string)$forum['af_atf_card_image'], 'selection'=>'', 'remove'=>false,
        'record'=>af_atf_forum_image_decode((string)$forum['af_atf_card_image']),
        'resources'=>af_atf_forum_image_resources($forums, $fid),
    ];
    if ($mybb->request_method === 'post') {
        $limit = ini_parse_quantity((string)ini_get('post_max_size'));
        if (!$mybb->get_input('my_post_key') && $limit > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $limit) {
            $error = 'Сервер отклонил размер запроса. Выберите файл меньшего размера.';
        } elseif (!verify_post_check($mybb->get_input('my_post_key'), true)) {
            $error = 'Сессия устарела. Обновите страницу и повторите сохранение.';
        } else {
            $error = af_atf_forum_image_admin_save($fid, $state);
        }
        if ($error !== '') echo '<p class="error">'.af_atf_header_escape($error).'</p>';
    }
    echo '<p>'.AF_Admin_UI::link(AF_Admin_Adaptivethemeframework::url('studio',
        ['studio_area'=>'families','forum_policy'=>'forum:'.$fid]).'#atf-studio-policies',
        \ATF\Application\StudioText::raw('forum_style_open_studio')).'</p>';
    af_atf_forum_image_admin_editor($fid, $state);
}

/** Resource selection uses known records, never a submitted file path. */
function af_atf_forum_image_resources(array $forums, int $current): array
{
    global $mybb;
    $resources = [];
    foreach (af_atf_config_library('backgrounds')['library']['records'] as $id => $record) {
        if (af_atf_background_file($record['image'])) $resources['global-'.$id] = $record;
    }
    foreach ($forums as $fid => $forum) {
        if ($fid === $current || $forum['type'] !== 'f') continue;
        $record = af_atf_forum_image_decode((string)$forum['af_atf_card_image']);
        if (!af_atf_background_file($record['image'])) continue;
        $record['label'] = (string)$forum['name'];
        $resources['forum-'.$fid] = $record;
    }
    return $resources;
}

function af_atf_forum_image_admin_icon(array $forum): string
{
    $raw = trim((string)($forum['af_fa_icon'] ?? ''));
    if (!preg_match('/^(?:(?:fa-solid|fa-regular|fa-brands|fa-light|fa-thin|fa-duotone|fas|far|fab) )?fa-[a-z0-9-]{1,48}$/D', $raw)) return '';
    $icon = str_contains($raw, ' ') ? $raw : 'fa-solid '.$raw;
    return '<i class="'.af_atf_header_escape($icon).'" aria-hidden="true"></i>';
}

function af_atf_forum_image_admin_tree(int $parent, array $forums, array $branches, string $category = ''): void
{
    $e = 'af_atf_header_escape';
    echo '<ul class="atf-acp-forum-tree">';
    foreach ($branches[$parent] ?? [] as $fid) {
        $forum = $forums[$fid];
        $name = $e((string)$forum['name']);
        $isCategory = $forum['type'] === 'c';
        $nested = !empty($branches[$fid]);
        echo '<li>';
        if ($nested) {
            echo '<details'.($parent === 0 ? ' open' : '').'><summary>'
                .($isCategory ? '<strong>'.$name.'</strong> <small>Категория</small>' : $name.' <small>Подфорумы</small>').'</summary>';
        }
        if ($isCategory && !$nested) {
            echo '<div class="af-acp-panel"><strong>'.$name.'</strong> <small>Категория</small></div>';
        } elseif (!$isCategory) {
            $record = af_atf_forum_image_decode((string)$forum['af_atf_card_image']);
            $hasImage = af_atf_background_file($record['image']) !== null;
            $thumb = af_atf_background_file($record['thumbnail']) ? $record['thumbnail'] : $record['image'];
            echo '<div class="af-acp-panel atf-acp-forum-row">';
            if ($hasImage) echo '<img src="'.$e(af_atf_style_url($thumb)).'" alt="" loading="lazy">';
            else echo '<span class="af-acp-iconbox" aria-hidden="true">'.AF_Admin_UI::icon('filesystem').'</span>';
            echo '<div><strong>'.af_atf_forum_image_admin_icon($forum).' '.$name.'</strong>'
                .($category === '' ? '' : '<small>'.$category.'</small>').'</div>'
                .(!$hasImage ? AF_Admin_UI::badge($record['image'] === '' ? 'Без изображения' : 'Файл недоступен')
                    : ($record['enabled'] ? AF_Admin_UI::badge('Включено', 'success') : AF_Admin_UI::badge('Отключено')))
                .AF_Admin_UI::link(af_atf_forum_image_admin_url($fid), 'Настроить оформление').'</div>';
        }
        if ($nested) {
            af_atf_forum_image_admin_tree($fid, $forums, $branches, $isCategory ? $name : $category);
            echo '</details>';
        }
        echo '</li>';
    }
    echo '</ul>';
}

function af_atf_forum_image_admin_save(int $fid, array &$state): string
{
    global $db, $cache, $mybb;
    $raw = $state['raw'];
    if (!hash_equals(hash('sha256', $raw), $mybb->get_input('atf_forum_image_revision'))) {
        return 'Изображение форума было изменено. Обновите страницу перед сохранением.';
    }
    $input = $mybb->get_input('atf_forum_image_effects', MyBB::INPUT_ARRAY);
    foreach (af_atf_forum_image_inheritable() as $key) {
        if ($mybb->get_input('atf_forum_inherit_'.$key) === '1') $input[$key] = '';
    }
    $effects = af_atf_forum_image_effects($input, true);
    if ($effects === null) return 'Проверьте допустимые диапазоны параметров изображения.';

    $selection = $mybb->get_input('atf_forum_image_resource');
    $remove = $mybb->get_input('atf_forum_image_remove') === '1';
    $current = $state['record'];
    $record = array_replace($current, ['effects'=>$effects, 'enabled'=>$mybb->get_input('atf_forum_image_enabled') === '1']);
    $state = array_replace($state, ['record'=>$record, 'remove'=>$remove, 'selection'=>$selection]);
    $upload = $_FILES['atf_background_file'] ?? [];
    $files = [];
    $committed = false;
    try {
        if ($remove) {
            $record = array_replace($record, ['image'=>'','thumbnail'=>'','original'=>'','cleared'=>true]);
        } elseif (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $files = af_atf_background_upload($upload, true);
            $record = array_replace($record, $files, ['cleared'=>false]);
        } elseif ($selection !== '') {
            $resource = $state['resources'][$selection] ?? null;
            if (!$resource) return 'Выбранное изображение больше недоступно.';
            $record = array_replace($record, array_intersect_key($resource, array_flip(['image','thumbnail','original'])), ['cleared'=>false]);
        }
        if ($record !== $current) {
            $json = json_encode($record, JSON_UNESCAPED_SLASHES);
            if ($json === false || strlen($json) > 2048) return 'Назначение изображения превышает допустимый размер.';
            $db->update_query('forums', ['af_atf_card_image'=>$db->escape_string($json)],
                "fid={$fid} AND type='f' AND af_atf_card_image='".$db->escape_string($raw)."'");
            if ($db->affected_rows() !== 1) return 'Назначение изменилось в другой сессии. Обновите страницу.';
            $committed = true;
            $cache->update_forums();
            log_admin_action($fid, (string)$state['forum']['name']);
        }
    } catch (RuntimeException $error) {
        return $error->getMessage();
    } finally {
        if (!$committed && $files) af_atf_background_discard_upload($files);
    }
    flash_message('Оформление форума сохранено.', 'success');
    admin_redirect(af_atf_forum_image_admin_url($fid));
    return '';
}

function af_atf_forum_image_admin_editor(int $fid, array $state): void
{
    global $mybb;
    $e = 'af_atf_header_escape';
    AF_Admin_Adaptivethemeframework::asset('background-upload.js');
    AF_Admin_Adaptivethemeframework::asset('forum-image-admin.js');
    $record = $state['record'];
    $image = af_atf_background_file($record['image']) ? af_atf_style_url($record['image']) : '';
    $thumbnail = af_atf_background_file($record['thumbnail']) ? af_atf_style_url($record['thumbnail']) : $image;
    echo '<p><a href="'.$e(af_atf_forum_image_admin_url()).'">К дереву форумов</a></p>'
        .'<form action="'.$e(af_atf_forum_image_admin_url($fid)).'" method="post" enctype="multipart/form-data"'
        .' class="atf-acp-forum-image" data-atf-forum-editor data-atf-current-image="'.$e($image).'">'
        .'<input type="hidden" name="my_post_key" value="'.$e($mybb->post_code).'">'
        .'<input type="hidden" name="atf_forum_image_revision" value="'.hash('sha256', $state['raw']).'">'
        .'<div class="atf-acp-constructor-grid"><fieldset class="af-acp-panel"><legend>'.$e((string)$state['forum']['name']).'</legend>';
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
        $name = 'atf_forum_image_effects['.$key.']';
        $inherit = in_array($key, af_atf_forum_image_inheritable(), true);
        $extra = $inherit ? '<label><input type="checkbox" name="atf_forum_inherit_'.$key.'" value="1"'
            .($value === '' ? ' checked' : '').'> По пресету</label>' : '';
        echo af_atf_image_admin_range($name, $label, $min, $max, $value === '' ? $default : $value,
            $value === '' ? 'По пресету' : $value.'%', ['data-atf-forum-effect'=>$key], $extra);
    }
    echo '<div class="atf-acp-actions"><button class="af-acp-primary" type="submit">Сохранить оформление</button></div>'
        .'</fieldset>'.af_atf_forum_image_admin_preview($state, $image).'</div>';

    echo '</form>';
}

/** Fill the same owned seed used by public forumbits with ACP-safe sample values. */
function af_atf_forum_image_admin_preview(array $state, string $image): string
{
    $e = 'af_atf_header_escape';
    $forum = $state['forum'];
    $icon = af_atf_forum_image_admin_icon($forum);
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
        '{$forum_viewers_text}'=>'', '{$modlist}'=>'',
        "<!--atf-subforums:{\$forum['fid']}-->{\$subforums}<!--/atf-subforums-->"=>'',
        '{$threads}'=>(string)(int)$forum['threads'], '{$posts}'=>(string)(int)$forum['posts'],
        '{$unapproved[\'unapproved_threads\']}'=>'', '{$unapproved[\'unapproved_posts\']}'=>'',
        '{$lang->forumbit_threads}'=>'Темы', '{$lang->forumbit_posts}'=>'Сообщения', '{$lastpost}'=>$last,
        '<!--atf-index-card-frame-->'=>$art.$frame('card'),
        '<!--atf-index-forum-icon-->'=>$frame('icon').($icon ?: $symbol('star')),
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
    return '<section id="atf-forum-preview" class="af-acp-panel atf-acp-card atf-acp-preview atf-acp-forum-preview">'
        .'<h3>Предпросмотр карточки</h3><div class="atf-acp-fields">'.$controls.'</select></label></div>'
        .'<div class="af-acp-preview-surface atf-index" data-layout="grid" style="'.$e(af_atf_style_tokens($policy['presets'][$active])).'">'
        .af_adaptivethemeframework_frame_library().$card.'</div></section>';
}
