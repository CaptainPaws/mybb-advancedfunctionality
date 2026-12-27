<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

class AF_Admin_AdvancedRules
{
    private const BASE = 'index.php?module=advancedfunctionality&af_view=advancedrules';

    public static function dispatch(): void
    {
        global $mybb, $page;

        if (!self::allowed()) {
            $page->output_error(af_advancedrules_t('forbidden'));
            return;
        }
        $requested = $mybb->get_input('document');
        $type = $requested === '' ? 'rules' : $requested;
        $tab = $mybb->get_input('tab');
        if (!in_array($type, ['rules', 'faq'], true)) {
            $page->output_error(af_advancedrules_t('missing'));
            return;
        }
        $url = self::url($type, $tab === 'settings' ? ['tab'=>'settings'] : []);
        $row = af_advancedrules_read($type, true);
        if (!$row) {
            $page->output_error(af_advancedrules_t('unavailable'));
            return;
        }

        $attempt = [];
        try {
            $draft = af_advancedrules_decode($row['draft']);
            if ($mybb->request_method === 'post') {
                self::submit($type, $row, $draft);
                flash_message(af_advancedrules_t('saved'), 'success');
                admin_redirect($url);
            }
        } catch (DomainException $error) {
            $page->output_error(af_advancedrules_t($error->getMessage()));
            if (!isset($draft)) return;
            if (in_array($error->getMessage(), ['invalid_title','invalid_parent','invalid_content','document_size','write_failed','stale'], true)
                && $mybb->request_method === 'post' && $mybb->get_input('target_document') === $type
                && verify_post_check($mybb->get_input('my_post_key'), true)) {
                $attempt = [
                    'title'=>$mybb->get_input('title'), 'content'=>$mybb->get_input('content'),
                    'order'=>$mybb->get_input('order'), 'parent'=>$mybb->get_input('parent', MyBB::INPUT_INT),
                    'enabled'=>$mybb->get_input('enabled') === 'yes',
                    'revision'=>$mybb->get_input('revision', MyBB::INPUT_INT),
                ];
            }
        }

        $tabs = [];
        foreach (['rules', 'faq', 'settings'] as $key) {
            $tabs[$key] = [
                'title'=>af_advancedrules_t($key === 'settings' ? $key : $key.'_tab'),
                'link'=>af_advancedrules_e($key === 'settings' ? self::url($type, ['tab'=>'settings']) : self::url($key)),
            ];
        }
        $page->output_nav_tabs($tabs, $tab === 'settings' ? 'settings' : $type);
        self::status($type, $row);

        $do = $mybb->get_input('do');
        $kind = $mybb->get_input('kind') === 'item' ? 'item' : 'category';
        $id = $mybb->get_input('id', MyBB::INPUT_INT);
        $revision = (int)$row['revision'];
        if ($do === 'preview') {
            $stylesheet = af_asset_build_url('/inc/plugins/advancedfunctionality/addons/advancedrules/assets/document.css');
            echo '<link rel="stylesheet" href="'.af_advancedrules_e($stylesheet).'">';
            echo af_advancedrules_render($type, $draft, 0, true);
        } elseif ($do === 'edit') {
            if ($id !== 0 && !isset($draft[$kind === 'item' ? 'items' : 'categories'][$id])) {
                $page->output_error(af_advancedrules_t('invalid_content'));
                return;
            }
            self::editor($type, $kind, $id, $draft, $revision, $attempt);
        } elseif ($do === 'delete') {
            if (!isset($draft[$kind === 'item' ? 'items' : 'categories'][$id])) {
                $page->output_error(af_advancedrules_t('invalid_content'));
                return;
            }
            self::deleteForm($type, $kind, $id, $draft, $revision);
        } elseif ($tab === 'settings') {
            self::settings($type, $draft, $revision, $attempt);
        } else {
            self::listing($type, $draft);
        }
    }

    private static function allowed(): bool
    {
        global $mybb;
        return !empty($mybb->user['uid']) && !empty($mybb->usergroup['cancp'])
            && check_admin_permissions(['module'=>'advancedfunctionality', 'action'=>'index'], false);
    }

    private static function url(string $type, array $query = []): string
    {
        return self::BASE.'&'.http_build_query(['document'=>$type] + $query, '', '&', PHP_QUERY_RFC3986);
    }

    private static function submit(string $type, array $row, array $draft): void
    {
        global $mybb;
        if (!self::allowed()) throw new DomainException('forbidden');
        if (!verify_post_check($mybb->get_input('my_post_key'), true)) throw new DomainException('confirm_required');
        if ($mybb->get_input('target_document') !== $type) throw new DomainException('invalid_content');
        $revision = $mybb->get_input('revision', MyBB::INPUT_INT);
        if ($revision !== (int)$row['revision']) throw new DomainException('stale');

        $operation = $mybb->get_input('operation');
        if ($operation === 'publish') {
            af_advancedrules_validate($draft);
            $publication = af_advancedrules_encode($draft);
            if ($publication !== $row['published']) {
                af_advancedrules_write($type, $revision, [
                    'published'=>$publication, 'previous'=>$row['published'], 'published_at'=>TIME_NOW,
                ]);
            }
        } elseif ($operation === 'restore') {
            if ($mybb->get_input('confirmed') !== 'yes' || $row['previous'] === null) throw new DomainException('confirm_required');
            af_advancedrules_decode($row['previous']);
            af_advancedrules_write($type, $revision, [
                'published'=>$row['previous'], 'previous'=>$row['published'], 'published_at'=>TIME_NOW,
            ]);
        } elseif ($operation === 'settings') {
            $title = trim($mybb->get_input('title'));
            if (mb_strlen($title) > 255) throw new DomainException('invalid_title');
            $draft['title'] = $title;
            $draft['description'] = $mybb->get_input('content');
            $draft['enabled'] = $mybb->get_input('enabled') === 'yes';
            self::save($type, $revision, $draft);
        } elseif (in_array($operation, ['edit', 'delete'], true)) {
            $kind = $mybb->get_input('kind');
            $id = $mybb->get_input('id', MyBB::INPUT_INT);
            $collection = match ($kind) {
                'item' => 'items',
                'category' => 'categories',
                default => throw new DomainException('invalid_content'),
            };
            if ($id < 0 || ($id !== 0 && !isset($draft[$collection][$id]))) throw new DomainException('invalid_content');

            if ($operation === 'edit') {
                $title = trim($mybb->get_input('title'));
                if ($title === '' || mb_strlen($title) > 255) throw new DomainException('invalid_title');
                $order = $mybb->get_input('order');
                if (!preg_match('/^\d{1,10}$/D', $order) || (int)$order > 4294967295) throw new DomainException('invalid_content');
                if (!$id) $id = $draft[$kind === 'item' ? 'next_item' : 'next_category']++;
                $draft[$collection][$id] = ['title'=>$title, 'order'=>(int)$order]
                    + ($kind === 'item' ? ['category'=>$mybb->get_input('parent', MyBB::INPUT_INT), 'body'=>$mybb->get_input('content')]
                        : ['parent'=>$mybb->get_input('parent', MyBB::INPUT_INT), 'description'=>$mybb->get_input('content')]);
            } else {
                if (!$id || $mybb->get_input('confirmed') !== 'yes') throw new DomainException('confirm_required');
                unset($draft[$collection][$id]);
                if ($kind === 'category') {
                    [$sections, $items] = self::affected($draft, $id);
                    $draft['categories'] = array_diff_key($draft['categories'], $sections);
                    $draft['items'] = array_diff_key($draft['items'], $items);
                }
            }
            self::save($type, $revision, $draft);
        } else {
            throw new DomainException('invalid_content');
        }

        log_admin_action('advancedrules', $type, $operation, $revision + 1);
    }

    private static function save(string $type, int $revision, array $draft): void
    {
        af_advancedrules_validate($draft);
        af_advancedrules_write($type, $revision, ['draft'=>af_advancedrules_encode($draft)]);
    }

    private static function affected(array $draft, int $id): array
    {
        $sections = array_filter($draft['categories'], static fn(array $section): bool => $section['parent'] === $id);
        $items = array_filter($draft['items'], static fn(array $item): bool =>
            $item['category'] === $id || isset($sections[$item['category']]));
        return [$sections, $items];
    }

    private static function status(string $type, array $row): void
    {
        global $mybb;
        $date = static fn(int $time): string => $time > 0
            ? af_advancedrules_e(strip_tags(my_date($mybb->settings['dateformat'].', '.$mybb->settings['timeformat'], $time)))
            : af_advancedrules_t('never');
        echo '<p>'.af_advancedrules_t($row['draft'] === $row['published'] ? 'in_sync' : 'draft')
            .' · '.af_advancedrules_t('revision').' '.(int)$row['revision']
            .' · '.af_advancedrules_t('updated').' '.$date((int)$row['updated_at'])
            .' · '.af_advancedrules_t('published').' '.$date((int)$row['published_at']).'</p>';
        echo '<p>'.self::link('public', af_advancedrules_url($type)).' · '
            .self::link('preview', self::url($type, ['do'=>'preview'])).'</p>';
        self::openForm($type, self::url($type), 'publish', (int)$row['revision']);
        echo '<p>'.self::button('publish').'</p></form>';
        if ($row['previous'] !== null) {
            self::openForm($type, self::url($type), 'restore', (int)$row['revision']);
            echo '<p>'.self::confirmation('confirm_restore').' '.self::button('restore').'</p></form>';
        }
    }

    private static function listing(string $type, array $draft): void
    {
        $categories = af_advancedrules_sorted_groups($draft['categories'], 'parent');
        $items = af_advancedrules_sorted_groups($draft['items'], 'category');
        echo '<p>'.self::link('add_section', self::url($type, ['do'=>'edit', 'kind'=>'category']));
        if ($categories) echo ' · '.self::link($type === 'faq' ? 'add_question' : 'add_rule', self::url($type, ['do'=>'edit', 'kind'=>'item']));
        echo '</p>';
        if (!$categories) {
            echo '<p>'.af_advancedrules_t('empty').'</p>';
            return;
        }
        $table = new Table;
        foreach (['title', 'order', 'edit', 'delete'] as $column) $table->construct_header(af_advancedrules_t($column));
        foreach ($categories[0] as $id => $section) {
            self::listingRow($table, $type, (int)$id, $section, 'category', 0);
            foreach ($categories[$id] ?? [] as $child => $subsection) {
                self::listingRow($table, $type, (int)$child, $subsection, 'category', 1);
                foreach ($items[$child] ?? [] as $itemId => $item) self::listingRow($table, $type, (int)$itemId, $item, 'item', 2);
            }
            foreach ($items[$id] ?? [] as $itemId => $item) self::listingRow($table, $type, (int)$itemId, $item, 'item', 1);
        }
        $table->output(af_advancedrules_e(af_advancedrules_title($type, $draft)));
    }

    private static function listingRow(Table $table, string $type, int $id, array $row, string $kind, int $depth): void
    {
        $source = $row['body'] ?? $row['description'];
        af_advancedrules_markup($source, $filtered);
        $fragment = trim(preg_replace('/\s+/u', ' ', strip_tags($source)) ?? '');
        $title = str_repeat('&nbsp;&nbsp;&nbsp;', $depth).af_advancedrules_e($row['title']);
        if ($filtered) $title .= ' <strong>('.af_advancedrules_t('markup').')</strong>';
        if ($fragment !== '') $title .= '<br><small>'.af_advancedrules_e(mb_strimwidth($fragment, 0, 100, '…')).'</small>';
        $table->construct_cell($title);
        $table->construct_cell((string)$row['order']);
        $table->construct_cell(self::link('edit', self::url($type, ['do'=>'edit', 'kind'=>$kind, 'id'=>$id])));
        $table->construct_cell(self::link('delete', self::url($type, ['do'=>'delete', 'kind'=>$kind, 'id'=>$id])));
        $table->construct_row();
    }

    private static function editor(string $type, string $kind, int $id, array $draft, int $revision, array $attempt): void
    {
        global $page;
        $isItem = $kind === 'item';
        $row = $draft[$isItem ? 'items' : 'categories'][$id] ?? null;
        if ($isItem && !$draft['categories']) {
            $page->output_error(af_advancedrules_t('invalid_parent'));
            return;
        }
        self::openForm($type, self::url($type, ['do'=>'edit', 'kind'=>$kind, 'id'=>$id]), 'edit', $attempt['revision'] ?? $revision, ['kind'=>$kind, 'id'=>(string)$id]);
        echo '<p>'.self::text('title', 'title', $attempt['title'] ?? $row['title'] ?? '', 255, true).'</p>';
        echo '<p><label>'.af_advancedrules_t($isItem ? 'section' : 'parent').' <select name="parent">';
        $selected = $attempt['parent'] ?? ($isItem ? ($row['category'] ?? 0) : ($row['parent'] ?? 0));
        if (!$isItem) echo '<option value="0">'.af_advancedrules_t('top_level').'</option>';
        $groups = af_advancedrules_sorted_groups($draft['categories'], 'parent');
        $hasChildren = !empty($groups[$id]) && $id !== 0;
        foreach ($groups[0] ?? [] as $parent => $entry) {
            if (!$isItem && ($hasChildren || $id === $parent)) continue;
            self::option((int)$parent, $entry['title'], $selected);
            if ($isItem) {
                foreach ($groups[$parent] ?? [] as $child => $sub) self::option((int)$child, '– '.$sub['title'], $selected);
            }
        }
        echo '</select></label></p><p><label>'.af_advancedrules_t('order').' <input name="order" type="number" min="0" max="4294967295" required value="'
            .af_advancedrules_e($attempt['order'] ?? (string)($row['order'] ?? 10)).'"></label></p>';
        $source = $attempt['content'] ?? $row[$isItem ? 'body' : 'description'] ?? '';
        self::textarea($isItem ? ($type === 'faq' ? 'answer' : 'body') : 'description', $source);
        echo '<p>'.self::button('save').' '.self::link('cancel', self::url($type)).'</p></form>';
    }

    private static function settings(string $type, array $draft, int $revision, array $attempt): void
    {
        global $db;
        $settingGroup = (int)$db->fetch_field($db->simple_select('settinggroups', 'gid', "name='af_advancedrules'"), 'gid');
        if ($settingGroup) echo '<p>'.self::link('forum_settings', 'index.php?module=config-settings&action=change&gid='.$settingGroup).'</p>';
        foreach (['rules','faq'] as $key) echo self::link($key.'_tab', self::url($key, ['tab'=>'settings'])).' ';
        self::openForm($type, self::url($type, ['tab'=>'settings']), 'settings', $attempt['revision'] ?? $revision);
        echo '<p>'.self::text('title', 'title', $attempt['title'] ?? $draft['title'], 255).'</p>';
        self::textarea('description', $attempt['content'] ?? $draft['description']);
        echo '<p><label><input type="checkbox" name="enabled" value="yes"'.(($attempt['enabled'] ?? $draft['enabled']) ? ' checked' : '').'> '
            .af_advancedrules_t('enabled').'</label></p><p>'.self::button('save').'</p></form>';
    }

    private static function deleteForm(string $type, string $kind, int $id, array $draft, int $revision): void
    {
        $row = $draft[$kind === 'item' ? 'items' : 'categories'][$id] ?? null;
        echo '<h3>'.af_advancedrules_e($row['title']).'</h3>';
        if ($kind === 'category') {
            [$sections, $items] = self::affected($draft, $id);
            echo '<p>'.sprintf(af_advancedrules_t('delete_count'), count($sections), count($items)).'</p>';
        }
        self::openForm($type, self::url($type), 'delete', $revision, ['kind'=>$kind, 'id'=>(string)$id]);
        echo '<p>'.self::confirmation('confirm_delete').'</p><p>'.self::button('delete').' '
            .self::link('cancel', self::url($type)).'</p></form>';
    }

    private static function openForm(string $type, string $url, string $operation, int $revision, array $values = []): void
    {
        global $mybb;
        echo '<form method="post" action="'.af_advancedrules_e($url).'">';
        foreach ($values + ['operation'=>$operation, 'target_document'=>$type, 'revision'=>(string)$revision, 'my_post_key'=>$mybb->post_code] as $name => $value) {
            echo '<input type="hidden" name="'.$name.'" value="'.af_advancedrules_e($value).'">';
        }
    }

    private static function textarea(string $label, string $source): void
    {
        global $lang, $mybb;
        echo '<p><label for="ar-acp-content">'.af_advancedrules_t($label).'</label><br>'
            .'<textarea id="ar-acp-content" name="content" rows="18" cols="85">'.af_advancedrules_e($source).'</textarea></p>';
        af_advancedrules_markup($source, $filtered);
        if ($filtered) {
            // Keep the original source available for corrections without a WYSIWYG round trip.
            echo '<p>'.af_advancedrules_t('legacy').'</p>';
            return;
        }
        echo '<p>'.af_advancedrules_t('editor_hint').'</p>';
        $assets = [
            'jscripts/sceditor/themes/default.css',
            'jscripts/sceditor/jquery.sceditor.min.js',
            'jscripts/sceditor/jquery.sceditor.bbcode.min.js',
            'jscripts/bbcodes_sceditor.js',
        ];
        foreach ($assets as $file) {
            if (!is_file(MYBB_ROOT.$file) || empty($mybb->settings['bbcodeinserter'])) return;
        }
        echo '<link rel="stylesheet" href="../'.$assets[0].'">';
        foreach (array_slice($assets, 1) as $file) echo '<script src="../'.$file.'"></script>';
        $lang->load('global', true, true);
        echo build_mycode_inserter('ar-acp-content', false);
    }

    private static function confirmation(string $key): string
    {
        return '<label><input type="checkbox" name="confirmed" value="yes" required> '.af_advancedrules_t($key).'</label>';
    }

    private static function option(int $id, string $label, int $selected): void
    {
        echo '<option value="'.$id.'"'.($id === $selected ? ' selected' : '').'>'.af_advancedrules_e($label).'</option>';
    }

    private static function text(string $label, string $name, string $value, int $max, bool $required = false): string
    {
        return '<label>'.af_advancedrules_t($label).' <input type="text" name="'.$name.'" value="'
            .af_advancedrules_e($value).'" maxlength="'.$max.'"'.($required ? ' required' : '').'></label>';
    }

    private static function link(string $label, string $url): string
    {
        return '<a href="'.af_advancedrules_e($url).'">'.af_advancedrules_t($label).'</a>';
    }

    private static function button(string $label): string
    {
        return '<button class="button" type="submit">'.af_advancedrules_t($label).'</button>';
    }
}
