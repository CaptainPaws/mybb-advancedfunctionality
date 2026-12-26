<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/knowledgebase.php';

class AF_Admin_KnowledgeBase
{
    /**
     * AF ACP Router Canon:
     * /admin/index.php?module=advancedfunctionality&af_view=knowledgebase&do=...
     *
     * Мы НЕ используем tab/action/act, потому что они могут быть служебными.
     * Используем do=types|kinds|type_new|type_edit|type_delete|kind_new|kind_edit|kind_delete
     */
    private static function baseUrl(string $do, array $params = []): string
    {
        $q = array_merge([
            'module'  => 'advancedfunctionality',
            'af_view' => 'knowledgebase',
            'do'      => $do,
        ], $params);

        return 'index.php?' . http_build_query($q, '', '&');
    }

    private static function getDo(): string
    {
        $do = isset($_GET['do']) ? (string)$_GET['do'] : 'types';
        $allowed = [
            'types','kinds','competencies','specializations','acs_actions','origin_variant_repair',
            'type_new','type_edit','type_delete',
            'kind_new','kind_edit','kind_delete',
        ];
        if (!in_array($do, $allowed, true)) {
            $do = 'types';
        }
        return $do;
    }

    public static function dispatch(): void
    {
        global $db;

        $do = self::getDo();

        // POST
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!verify_post_check((string)($_POST['my_post_key'] ?? ''), true)) {
                flash_message('Недействительный ключ подтверждения.', 'error');
                admin_redirect(self::baseUrl('types'));
                return;
            }

            if ($do === 'type_new' || $do === 'type_edit') {
                self::saveType(); // redirect+exit
            } elseif ($do === 'kind_new' || $do === 'kind_edit') {
                self::saveKind(); // redirect+exit
            }
        }

        // DELETE (GET + my_post_key)
        if ($do === 'type_delete') {
            self::deleteType(); // redirect+exit
        }
        if ($do === 'kind_delete') {
            self::deleteKind(); // redirect+exit
        }

        // UI shell
        echo '<div class="group"><h3>Knowledge Base</h3>';
        echo '<div class="border_wrapper" style="padding:12px;">';

        echo '<p>';
        echo '<a class="button" href="'.htmlspecialchars_uni(self::baseUrl('types')).'">KB → Типы</a> ';
        echo '<a class="button" href="'.htmlspecialchars_uni(self::baseUrl('kinds')).'">KB → Подтипы предметов</a> ';
        echo '<a class="button" href="'.htmlspecialchars_uni(self::baseUrl('competencies')).'">'
            .htmlspecialchars_uni(af_kb_competency_label('catalog')).'</a> ';
        echo '<a class="button" href="'.htmlspecialchars_uni(self::baseUrl('specializations')).'">'
            .htmlspecialchars_uni(af_kb_specialization_label('catalog')).'</a>';
        echo ' <a class="button" href="' . htmlspecialchars_uni(self::baseUrl('origin_variant_repair')) . '">Origin Variant · legacy percent</a>';
        echo ' <a class="button" href="'.htmlspecialchars_uni(self::baseUrl('acs_actions')).'">'.self::actionLabel('catalog').'</a>';
        echo '</p>';

        // render by do
        if ($do === 'kinds' || $do === 'kind_new' || $do === 'kind_edit') {
            self::renderKinds($do);
        } elseif ($do === 'competencies') {
            self::renderCompetencies();
        } elseif ($do === 'origin_variant_repair') {
            require_once __DIR__ . '/modules/OriginVariantRepair.php';
            AF_KB_OriginVariantRepair::render(self::baseUrl('origin_variant_repair'));
        } elseif ($do === 'specializations') {
            self::renderSpecializations();
        } elseif ($do === 'acs_actions') {
            self::renderActions();
        } else {
            self::renderTypes($do);
        }

        echo '</div></div>';
    }

    private static function renderCompetencies(): void
    {
        global $db, $mybb;
        if (!af_kb_can_edit()) return;
        if (!af_kb_find_type_row(AF_KB_COMPETENCY_TYPE) || !$db->table_exists('af_kb_entry_categories')) {
            echo '<p>'.htmlspecialchars_uni(af_kb_competency_label('install_type')).'</p>';
            return;
        }
        require_once __DIR__.'/../advancedcombatsystem/modules/Domain/CompetenceRank.php';
        $label = static fn(string $key): string => htmlspecialchars_uni(af_kb_competency_label($key));
        $link = static fn(string $action, array $params = []): string => htmlspecialchars_uni(
            rtrim($mybb->settings['bburl'], '/').'/misc.php?'.http_build_query(
                ['action'=>$action, 'type'=>AF_KB_COMPETENCY_TYPE] + $params, '', '&', PHP_QUERY_RFC3986));

        if (af_kb_categories_enabled()) {
            echo '<p><a class="button" href="'.$link('kb_edit').'">'.$label('create').'</a> ';
            if (af_kb_cat_can_manage()) {
                echo '<a class="button" href="'.$link('kb_manage_categories').'">'.$label('manage_categories').'</a>';
            }
            echo '</p>';
        } else {
            echo '<p>'.$label('enable_categories').'</p>';
        }
        $rankLabels = [];
        foreach (AF_ACS_CompetenceRank::cases() as $rank) {
            $rankLabels[] = $label('rank_'.strtolower($rank->name)).' ('.$rank->value.')';
        }
        echo '<p>'.implode(' · ', $rankLabels).'</p>';

        $search = trim($mybb->get_input('q'));
        $category = $mybb->get_input('cat', MyBB::INPUT_INT);
        $categories = af_kb_cat_get_flat(AF_KB_COMPETENCY_TYPE);
        $form = new Form('index.php', 'get');
        foreach (['module'=>'advancedfunctionality', 'af_view'=>'knowledgebase', 'do'=>'competencies'] as $name=>$value) {
            echo $form->generate_hidden_field($name, $value);
        }
        $options = [0=>af_kb_competency_label('all_categories')];
        foreach ($categories as $id=>$row) $options[$id] = af_kb_pick_text($row, 'title');
        echo '<label>'.$label('search').' '.$form->generate_text_box('q', $search).'</label> ';
        echo '<label>'.$label('category').' '.$form->generate_select_box('cat', $options, $category).'</label> ';
        echo $form->generate_submit_button(af_kb_competency_label('search'));
        $form->end();

        $prefix = TABLE_PREFIX;
        $where = "e.type='".AF_KB_COMPETENCY_TYPE."'";
        if ($search !== '') {
            $like = $db->escape_string_like($search);
            $where .= " AND (e.`key` LIKE '%{$like}%' OR e.title_ru LIKE '%{$like}%' OR e.title_en LIKE '%{$like}%')";
        }
        if ($category > 0) {
            $where .= " AND c.cat_id={$category}";
        }
        $from = "FROM {$prefix}af_kb_entries e LEFT JOIN {$prefix}af_kb_entry_categories c ON c.entry_id=e.id AND c.is_primary=1 WHERE {$where}";
        $total = (int)$db->fetch_field($db->query("SELECT COUNT(*) AS total {$from}"), 'total');
        $page = min(max(1, $mybb->get_input('page', MyBB::INPUT_INT)), max(1, (int)ceil($total / AF_KB_PERPAGE)));
        $offset = ($page - 1) * AF_KB_PERPAGE;
        $query = $db->query("SELECT e.`key`,e.title_ru,e.title_en,e.active,e.sortorder,c.cat_id {$from}
            ORDER BY e.sortorder,e.`key` LIMIT {$offset},".AF_KB_PERPAGE);
        $table = new Table;
        foreach (['key','title','category','active','order','edit'] as $column) $table->construct_header($label($column));
        while ($row = $db->fetch_array($query)) {
            $table->construct_cell(htmlspecialchars_uni($row['key']));
            $table->construct_cell(htmlspecialchars_uni(af_kb_pick_text($row, 'title')));
            $table->construct_cell(htmlspecialchars_uni(af_kb_pick_text($categories[(int)$row['cat_id']] ?? [], 'title')));
            $table->construct_cell(!empty($row['active']) && af_kb_competency_category_active((int)$row['cat_id'], $categories)
                ? $label('active') : $label('disabled'));
            $table->construct_cell((string)(int)$row['sortorder']);
            $table->construct_cell('<a href="'.$link('kb_edit', ['key'=>$row['key']]).'">'.$label('edit').'</a>');
            $table->construct_row();
        }
        if ($total === 0) {
            $table->construct_cell($label('empty'), ['colspan'=>6]);
            $table->construct_row();
        }
        $table->output($label('catalog'));
        if ($total > AF_KB_PERPAGE) {
            echo draw_admin_pagination($page, AF_KB_PERPAGE, $total, self::baseUrl('competencies', ['q'=>$search,'cat'=>$category]));
        }
    }

    private static function renderSpecializations(): void
    {
        global $db, $mybb;
        if (!af_kb_can_edit()) return;
        $label = static fn(string $key): string => htmlspecialchars_uni(af_kb_specialization_label($key));
        if (!af_kb_find_type_row(AF_KB_SPECIALIZATION_TYPE)) {
            echo '<p>'.$label('install_type').'</p>';
            return;
        }
        $edit = static fn(string $type, array $params = []): string => htmlspecialchars_uni(
            rtrim($mybb->settings['bburl'], '/').'/misc.php?'.http_build_query(
                ['action'=>'kb_edit', 'type'=>$type] + $params, '', '&', PHP_QUERY_RFC3986));
        echo '<p><a class="button" href="'.$edit(AF_KB_SPECIALIZATION_TYPE).'">'.$label('create').'</a></p>';

        $classes = [];
        $query = $db->simple_select('af_kb_entries', '`key`,title_ru,title_en', "type='arpg_archetype'",
            ['order_by'=>'sortorder, `key`']);
        while ($row = $db->fetch_array($query)) $classes[$row['key']] = af_kb_pick_text($row, 'title') ?: $row['key'];
        $class = $mybb->get_input('class');
        if (!isset($classes[$class])) $class = '';
        $status = $mybb->get_input('status');
        if (!in_array($status, ['active','disabled'], true)) $status = '';
        $search = trim($mybb->get_input('q'));
        $form = new Form('index.php', 'get');
        foreach (['module'=>'advancedfunctionality','af_view'=>'knowledgebase','do'=>'specializations'] as $name=>$value) {
            echo $form->generate_hidden_field($name, $value);
        }
        echo '<label>'.$label('search').' '.$form->generate_text_box('q', $search).'</label> ';
        echo '<label>'.$label('classes').' '.$form->generate_select_box('class',
            [''=>af_kb_specialization_label('all_classes')] + $classes, $class).'</label> ';
        echo '<label>'.$label('status').' '.$form->generate_select_box('status', [
            ''=>af_kb_specialization_label('all_statuses'),'active'=>af_kb_specialization_label('active'),
            'disabled'=>af_kb_specialization_label('disabled'),
        ], $status).'</label> ';
        echo $form->generate_submit_button(af_kb_specialization_label('search'));
        $form->end();
        if ($class !== '') {
            echo '<p><a href="'.$edit('arpg_archetype', ['key'=>$class]).'">'.$label('class_limit').'</a></p>';
        }

        $where = "type='".AF_KB_SPECIALIZATION_TYPE."'";
        if ($status !== '') $where .= $status === 'active' ? ' AND active=1' : ' AND active=0';
        if ($class !== '') $where .= ' AND '.af_kb_specialization_class_predicate($class);
        if ($search !== '') {
            $like = $db->escape_string_like($search);
            $where .= " AND (`key` LIKE '%{$like}%' OR title_ru LIKE '%{$like}%' OR title_en LIKE '%{$like}%')";
        }
        $total = (int)$db->fetch_field($db->simple_select('af_kb_entries', 'COUNT(*) AS total', $where), 'total');
        $page = min(max(1, $mybb->get_input('page', MyBB::INPUT_INT)), max(1, (int)ceil($total / AF_KB_PERPAGE)));
        $query = $db->simple_select('af_kb_entries', '*', $where, ['order_by'=>'sortorder, `key`',
            'limit_start'=>($page - 1) * AF_KB_PERPAGE, 'limit'=>AF_KB_PERPAGE]);
        $table = new Table;
        foreach (['key','title','classes','status','order','edit'] as $column) $table->construct_header($label($column));
        while ($row = $db->fetch_array($query)) {
            $issues = [];
            $rules = af_kb_arpg_acs_source($row, $issues)['rules'];
            $classLinks = [];
            foreach (is_array($rules['classes'] ?? null) ? $rules['classes'] : [] as $key) {
                if (!af_kb_specialization_key($key)) continue;
                $title = htmlspecialchars_uni($classes[$key] ?? $key);
                $classLinks[] = isset($classes[$key]) ? '<a href="'.$edit('arpg_archetype', ['key'=>$key]).'">'.$title.'</a>' : $title;
            }
            $table->construct_cell(htmlspecialchars_uni($row['key']));
            $table->construct_cell(htmlspecialchars_uni(af_kb_pick_text($row, 'title')));
            $table->construct_cell(implode(', ', $classLinks));
            $table->construct_cell($label($row['active'] ? 'active' : 'disabled'));
            $table->construct_cell((string)(int)$row['sortorder']);
            $table->construct_cell('<a href="'.$edit(AF_KB_SPECIALIZATION_TYPE, ['key'=>$row['key']]).'">'.$label('edit').'</a>');
            $table->construct_row();
        }
        if (!$total) {
            $table->construct_cell($label('empty'), ['colspan'=>6]);
            $table->construct_row();
        }
        $table->output($label('catalog'));
        if ($total > AF_KB_PERPAGE) {
            echo draw_admin_pagination($page, AF_KB_PERPAGE, $total,
                self::baseUrl('specializations', ['q'=>$search,'class'=>$class,'status'=>$status]));
        }
    }

    private static function actionLabel(string $key): string
    {
        require_once AF_ADDONS.'advancedcombatsystem/modules/Presentation/CheckLabels.php';
        return htmlspecialchars_uni(AF_ACS_CheckLabels::text('acp_'.$key));
    }

    private static function renderActions(): void
    {
        global $mybb,$db;
        if (!af_kb_can_edit()) return;
        require_once AF_ADDONS.'advancedcombatsystem/modules/Domain/ActionDefinition.php';
        $label=self::actionLabel(...);
        $category=$mybb->get_input('category');
        if (!in_array($category,AF_ACS_ActionDefinition::CATEGORIES,true)) $category='';
        $status=$mybb->get_input('status');
        if (!in_array($status,['enabled','disabled'],true)) $status='';
        $search=mb_substr(trim($mybb->get_input('q')),0,100);
        $form=new Form('index.php','get');
        foreach (['module'=>'advancedfunctionality','af_view'=>'knowledgebase','do'=>'acs_actions'] as $name=>$value) {
            echo $form->generate_hidden_field($name,$value);
        }
        $categories=[''=>$label('all')];
        foreach (AF_ACS_ActionDefinition::CATEGORIES as $choice) $categories[$choice]=$label('category_'.$choice);
        echo '<label>'.$label('search').' '.$form->generate_text_box('q',$search).'</label> '
            .'<label>'.$label('category').' '.$form->generate_select_box('category',$categories,$category).'</label> '
            .'<label>'.$label('status').' '.$form->generate_select_box('status',[''=>$label('all'),'enabled'=>$label('enabled'),'disabled'=>$label('disabled')],$status).'</label> ';
        echo $form->generate_submit_button($label('search'));
        $form->end();
        $json="IF(JSON_VALID(meta_json),meta_json,'{}')";
        $where="type='arpg_mechanics' AND JSON_UNQUOTE(JSON_EXTRACT(".$json.",'$.rules.service_kind'))='action_def'";
        if ($category!=='') $where.=" AND JSON_UNQUOTE(JSON_EXTRACT(".$json.",'$.rules.entries[0].action.category'))='".$db->escape_string($category)."'";
        $enabled="(active=1 AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(".$json.",'$.rules.entries[0].action.enabled')),'false')='true')";
        if ($status!=='') $where.=' AND '.($status==='enabled'?$enabled:'NOT '.$enabled);
        if ($search!=='') {
            $like=$db->escape_string_like($search);
            $where.=" AND (`key` LIKE '%".$like."%' OR title_ru LIKE '%".$like."%' OR title_en LIKE '%".$like."%')";
        }
        $total=(int)$db->fetch_field($db->simple_select('af_kb_entries','COUNT(*) AS total',$where),'total');
        $page=min(max(1,$mybb->get_input('page',MyBB::INPUT_INT)),max(1,(int)ceil($total/AF_KB_PERPAGE)));
        $rows=$db->simple_select('af_kb_entries','*',$where,['order_by'=>'sortorder, `key`','limit_start'=>($page-1)*AF_KB_PERPAGE,'limit'=>AF_KB_PERPAGE]);
        $table=new Table;
        foreach (['name','category','status','kind','diagnostics','edit'] as $column) $table->construct_header($label($column));
        while ($row=$db->fetch_array($rows)) {
            $issues=[];
            $source=af_kb_arpg_acs_source($row,$issues);
            $record=$source['rules']['entries'][0]['action']??[];
            $action=null;
            try { $action=new AF_ACS_ActionDefinition($record,$source['fingerprint']); } catch (Throwable) {}
            $table->construct_cell(htmlspecialchars_uni(af_kb_pick_text($row,'title').' · '.$row['key']));
            $table->construct_cell($categories[$record['category']??'']??'');
            $table->construct_cell($label($row['active']&&($record['enabled']??false)?'enabled':'disabled'));
            $table->construct_cell($action?htmlspecialchars_uni(AF_ACS_CheckLabels::text($action->check->kind->value)):'');
            $table->construct_cell(!$action||$issues?$label('invalid'):htmlspecialchars_uni(implode(', ',[
                ...array_column($action->check->requirements,'key'),...$record['capabilities'],
            ])));
            $url=rtrim($mybb->settings['bburl'],'/').'/misc.php?'.http_build_query(['action'=>'kb_edit','type'=>'arpg_mechanics','key'=>$row['key']]);
            $table->construct_cell('<a href="'.htmlspecialchars_uni($url).'">'.$label('edit').'</a>');
            $table->construct_row();
        }
        if (!$total) {
            $table->construct_cell($label('empty'),['colspan'=>6]);
            $table->construct_row();
        }
        $table->output($label('catalog'));
        if ($total>AF_KB_PERPAGE) echo draw_admin_pagination($page,AF_KB_PERPAGE,$total,
            self::baseUrl('acs_actions',['category'=>$category,'status'=>$status,'q'=>$search]));
    }

    private static function renderTypes(string $do): void
    {
        global $db, $mybb;

        // FORM
        if ($do === 'type_new' || $do === 'type_edit') {
            $id = (int)($_GET['id'] ?? 0);

            $row = [
                'id' => 0,
                'type_key' => '',
                'type' => '',
                'title_ru' => '',
                'title_en' => '',
                'desc_ru' => '',
                'desc_en' => '',
                'rules_schema' => 'af_kb.rules.v1',
                'ui_schema_json' => '{}',
                'is_active' => 1,
                'show_in_catalog' => 1,
                'sortorder' => 0
            ];

            if ($do === 'type_edit' && $id > 0) {
                $found = $db->fetch_array($db->simple_select('af_kb_types', '*', 'id='.$id, ['limit'=>1]));
                if ($found) {
                    $row = array_merge($row, $found);
                    $row['show_in_catalog'] = $found['show_in_catalog']
                        ?? (in_array($found['type'], af_kb_arpg_internal_types(), true) ? 0 : 1);
                    if (empty($row['type_key'])) {
                        $row['type_key'] = (string)($row['type'] ?? '');
                    }
                }
            }

            echo '<h4>'.(($do === 'type_edit' && $id) ? 'Редактировать тип' : 'Добавить тип').'</h4>';

            $actionUrl = self::baseUrl($do, ($do === 'type_edit' && $id) ? ['id' => $id] : []);

            echo '<form method="post" action="'.htmlspecialchars_uni($actionUrl).'">';
            echo '<input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'" />';
            echo '<input type="hidden" name="id" value="'.(int)$row['id'].'" />';

            echo '<p>type_key: <input type="text" name="type_key" value="'.htmlspecialchars_uni((string)$row['type_key']).'" required /></p>';
            echo '<p>title_ru: <input type="text" name="title_ru" value="'.htmlspecialchars_uni((string)$row['title_ru']).'" required /></p>';
            echo '<p>title_en: <input type="text" name="title_en" value="'.htmlspecialchars_uni((string)$row['title_en']).'" required /></p>';
            echo '<p>rules_schema: <input type="text" name="rules_schema" value="'.htmlspecialchars_uni((string)$row['rules_schema']).'" /></p>';
            echo '<p>sortorder: <input type="number" name="sortorder" value="'.(int)$row['sortorder'].'" /></p>';
            echo '<p><label><input type="checkbox" name="is_active" value="1" '.(!empty($row['active'] ?? $row['is_active']) ? 'checked' : '').' /> Тип активен</label><br>Определяет функциональную доступность типа и его записей для интеграций.</p>';
            echo '<p><label><input type="checkbox" name="show_in_catalog" value="1" '.(!empty($row['show_in_catalog']) ? 'checked' : '').' /> Показывать в каталоге KB</label><br>Управляет публичным каталогом. Служебные типы доступны редакторам по действующим правам.</p>';

            echo '<p>desc_ru:<br><textarea name="desc_ru" rows="3" style="width:100%;">'.htmlspecialchars_uni((string)$row['desc_ru']).'</textarea></p>';
            echo '<p>desc_en:<br><textarea name="desc_en" rows="3" style="width:100%;">'.htmlspecialchars_uni((string)$row['desc_en']).'</textarea></p>';
            echo '<p>ui_schema_json:<br><textarea name="ui_schema_json" rows="18" style="width:100%;">'.htmlspecialchars_uni((string)$row['ui_schema_json']).'</textarea></p>';

            echo '<p><button class="button button_yes" type="submit">Сохранить</button> ';
            echo '<a class="button" href="'.htmlspecialchars_uni(self::baseUrl('types')).'">Отмена</a></p>';

            echo '</form>';
            return;
        }

        // LIST
        echo '<p><a class="button" href="'.htmlspecialchars_uni(self::baseUrl('type_new')).'">Добавить тип</a></p>';

        echo '<table class="table">';
        echo '<tr><th>type_key</th><th>RU</th><th>EN</th><th>schema</th><th>Тип активен</th><th>В каталоге</th><th>sort</th><th></th></tr>';

        $q = $db->simple_select('af_kb_types', '*', '', ['order_by' => 'sortorder, type_key, type']);
        while ($row = $db->fetch_array($q)) {
            $key = (string)($row['type_key'] ?: $row['type']);

            $editUrl = self::baseUrl('type_edit', ['id' => (int)$row['id']]);
            $delUrl  = self::baseUrl('type_delete', [
                'id' => (int)$row['id'],
                'my_post_key' => $mybb->post_code
            ]);

            echo '<tr>';
            echo '<td>'.htmlspecialchars_uni($key).'</td>';
            echo '<td>'.htmlspecialchars_uni((string)$row['title_ru']).'</td>';
            echo '<td>'.htmlspecialchars_uni((string)$row['title_en']).'</td>';
            echo '<td>'.htmlspecialchars_uni((string)($row['rules_schema'] ?: 'af_kb.rules.v1')).'</td>';
            echo '<td>'.(!empty($row['active']) ? 'Да' : 'Нет').'</td>';
            $internal = in_array($key, af_kb_arpg_internal_types(), true) || in_array($row['type'], af_kb_arpg_internal_types(), true);
            echo '<td>'.($internal ? 'Нет (служебный)' : (!empty($row['show_in_catalog'] ?? 1) ? 'Да' : 'Нет')).'</td>';
            echo '<td>'.(int)$row['sortorder'].'</td>';
            echo '<td><a href="'.htmlspecialchars_uni($editUrl).'">edit</a> | <a href="'.htmlspecialchars_uni($delUrl).'">delete</a></td>';
            echo '</tr>';
        }

        echo '</table>';
    }

    private static function renderKinds(string $do): void
    {
        global $db, $mybb;

        // FORM
        if ($do === 'kind_new' || $do === 'kind_edit') {
            $id = (int)($_GET['id'] ?? 0);

            $row = [
                'id' => 0,
                'kind_key' => '',
                'title_ru' => '',
                'title_en' => '',
                'desc_ru' => '',
                'desc_en' => '',
                'ui_schema_json' => '{}',
                'is_active' => 1,
                'sortorder' => 0
            ];

            if ($do === 'kind_edit' && $id > 0) {
                $found = $db->fetch_array($db->simple_select('af_kb_item_kinds', '*', 'id='.$id, ['limit'=>1]));
                if ($found) {
                    $row = array_merge($row, $found);
                }
            }

            echo '<h4>'.(($do === 'kind_edit' && $id) ? 'Редактировать подтип' : 'Добавить подтип').'</h4>';

            $actionUrl = self::baseUrl($do, ($do === 'kind_edit' && $id) ? ['id' => $id] : []);

            echo '<form method="post" action="'.htmlspecialchars_uni($actionUrl).'">';
            echo '<input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'" />';
            echo '<input type="hidden" name="id" value="'.(int)$row['id'].'" />';

            echo '<p>kind_key: <input type="text" name="kind_key" value="'.htmlspecialchars_uni((string)$row['kind_key']).'" required /></p>';
            echo '<p>title_ru: <input type="text" name="title_ru" value="'.htmlspecialchars_uni((string)$row['title_ru']).'" required /></p>';
            echo '<p>title_en: <input type="text" name="title_en" value="'.htmlspecialchars_uni((string)$row['title_en']).'" required /></p>';
            echo '<p>sortorder: <input type="number" name="sortorder" value="'.(int)$row['sortorder'].'" /></p>';
            echo '<p>active: <input type="checkbox" name="is_active" value="1" '.(!empty($row['is_active']) ? 'checked' : '').' /></p>';

            echo '<p>ui_schema_json:<br><textarea name="ui_schema_json" rows="14" style="width:100%;">'.htmlspecialchars_uni((string)$row['ui_schema_json']).'</textarea></p>';

            echo '<p><button class="button button_yes" type="submit">Сохранить</button> ';
            echo '<a class="button" href="'.htmlspecialchars_uni(self::baseUrl('kinds')).'">Отмена</a></p>';

            echo '</form>';
            return;
        }

        // LIST
        echo '<p><a class="button" href="'.htmlspecialchars_uni(self::baseUrl('kind_new')).'">Добавить подтип</a></p>';

        echo '<table class="table">';
        echo '<tr><th>kind_key</th><th>RU</th><th>EN</th><th>active</th><th>sort</th><th></th></tr>';

        $q = $db->simple_select('af_kb_item_kinds', '*', '', ['order_by' => 'sortorder, kind_key']);
        while ($row = $db->fetch_array($q)) {

            $editUrl = self::baseUrl('kind_edit', ['id' => (int)$row['id']]);
            $delUrl  = self::baseUrl('kind_delete', [
                'id' => (int)$row['id'],
                'my_post_key' => $mybb->post_code
            ]);

            echo '<tr>';
            echo '<td>'.htmlspecialchars_uni((string)$row['kind_key']).'</td>';
            echo '<td>'.htmlspecialchars_uni((string)$row['title_ru']).'</td>';
            echo '<td>'.htmlspecialchars_uni((string)$row['title_en']).'</td>';
            echo '<td>'.(!empty($row['is_active']) ? '1' : '0').'</td>';
            echo '<td>'.(int)$row['sortorder'].'</td>';
            echo '<td><a href="'.htmlspecialchars_uni($editUrl).'">edit</a> | <a href="'.htmlspecialchars_uni($delUrl).'">delete</a></td>';
            echo '</tr>';
        }

        echo '</table>';
    }

    private static function saveType(): void
    {
        global $db;

        $id = (int)($_POST['id'] ?? 0);
        $key = preg_replace('~[^a-z0-9_]+~', '', strtolower((string)($_POST['type_key'] ?? '')));
        $schema = (string)($_POST['ui_schema_json'] ?? '{}');

        json_decode($schema, true);
        if (json_last_error() !== JSON_ERROR_NONE || $key === '') {
            flash_message('Ошибка JSON или type_key.', 'error');
            admin_redirect(self::baseUrl($id > 0 ? 'type_edit' : 'type_new', $id > 0 ? ['id' => $id] : []));
            exit;
        }

        if (!$db->field_exists('show_in_catalog', 'af_kb_types')) {
            flash_message('Обновите схему Knowledge Base через штатную активацию аддона.', 'error');
            admin_redirect(self::baseUrl('types'));
            return;
        }

        $existing = $id > 0
            ? $db->fetch_array($db->simple_select('af_kb_types', 'type,type_key,mechanic_key', 'id='.$id, ['limit'=>1]))
            : [];
        $existingKey = $existing['type_key'] ?? $existing['type'] ?? '';
        if (($key === AF_KB_SPECIALIZATION_TYPE || $existingKey === AF_KB_SPECIALIZATION_TYPE)
            && ($key !== $existingKey || ($existing['mechanic_key'] ?? null) !== 'arpg')) {
            flash_message(af_kb_specialization_label('install_type'), 'error');
            admin_redirect(self::baseUrl('types'));
            return;
        }
        if (($key === AF_KB_COMPETENCY_TYPE || $existingKey === AF_KB_COMPETENCY_TYPE)
            && ($key !== $existingKey || ($existing['mechanic_key'] ?? null) !== 'arpg')) {
            flash_message(af_kb_competency_label('install_type'), 'error');
            admin_redirect(self::baseUrl('types'));
            return;
        }
        $data = [
            'type' => $db->escape_string($key),
            'type_key' => $db->escape_string($key),
            'mechanic_key' => $db->escape_string((string)($existing['mechanic_key'] ?? af_kb_get_default_mechanic_mode())),
            'title_ru' => $db->escape_string((string)($_POST['title_ru'] ?? '')),
            'title_en' => $db->escape_string((string)($_POST['title_en'] ?? '')),
            'desc_ru' => $db->escape_string((string)($_POST['desc_ru'] ?? '')),
            'desc_en' => $db->escape_string((string)($_POST['desc_en'] ?? '')),
            'rules_schema' => $db->escape_string((string)($_POST['rules_schema'] ?? 'af_kb.rules.v1')),
            'ui_schema_json' => $db->escape_string($schema),
            'show_in_catalog' => empty($_POST['show_in_catalog']) ? 0 : 1,
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            'active' => !empty($_POST['is_active']) ? 1 : 0,
            'sortorder' => (int)($_POST['sortorder'] ?? 0),
            'updated_at' => TIME_NOW,
        ];

        if ($id > 0) {
            $db->update_query('af_kb_types', $data, 'id='.$id);
        } else {
            $db->insert_query('af_kb_types', $data);
        }

        flash_message('Тип сохранён.', 'success');
        admin_redirect(self::baseUrl('types'));
        exit;
    }

    private static function saveKind(): void
    {
        global $db;

        $id = (int)($_POST['id'] ?? 0);
        $key = preg_replace('~[^a-z0-9_]+~', '', strtolower((string)($_POST['kind_key'] ?? '')));
        $schema = (string)($_POST['ui_schema_json'] ?? '{}');

        json_decode($schema, true);
        if (json_last_error() !== JSON_ERROR_NONE || $key === '') {
            flash_message('Ошибка JSON или kind_key.', 'error');
            admin_redirect(self::baseUrl($id > 0 ? 'kind_edit' : 'kind_new', $id > 0 ? ['id' => $id] : []));
            exit;
        }

        $data = [
            'kind_key' => $db->escape_string($key),
            'title_ru' => $db->escape_string((string)($_POST['title_ru'] ?? '')),
            'title_en' => $db->escape_string((string)($_POST['title_en'] ?? '')),
            'ui_schema_json' => $db->escape_string($schema),
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            'sortorder' => (int)($_POST['sortorder'] ?? 0),
            'updated_at' => TIME_NOW,
        ];

        if ($id > 0) {
            $db->update_query('af_kb_item_kinds', $data, 'id='.$id);
        } else {
            $db->insert_query('af_kb_item_kinds', $data);
        }

        flash_message('Подтип сохранён.', 'success');
        admin_redirect(self::baseUrl('kinds'));
        exit;
    }

    private static function deleteType(): void
    {
        global $db;

        verify_post_check((string)($_GET['my_post_key'] ?? ''));
        $id = (int)($_GET['id'] ?? 0);

        $row = $db->fetch_array($db->simple_select('af_kb_types', '*', 'id='.$id, ['limit' => 1]));
        if (!$row) {
            admin_redirect(self::baseUrl('types'));
            exit;
        }

        $type = (string)($row['type_key'] ?: $row['type']);
        if ($type === AF_KB_SPECIALIZATION_TYPE || $row['type'] === AF_KB_SPECIALIZATION_TYPE) {
            flash_message(af_kb_specialization_label('disable_instead'), 'error');
            admin_redirect(self::baseUrl('types'));
            return;
        }
        if ($type === AF_KB_COMPETENCY_TYPE || $row['type'] === AF_KB_COMPETENCY_TYPE) {
            flash_message(af_kb_competency_label('disable_instead'), 'error');
            admin_redirect(self::baseUrl('types'));
            return;
        }
        $cnt = (int)$db->fetch_field(
            $db->simple_select('af_kb_entries', 'COUNT(*) AS cnt', "type='".$db->escape_string($type)."'"),
            'cnt'
        );

        if ($cnt > 0) {
            flash_message('Нельзя удалить: есть записи этого типа.', 'error');
            admin_redirect(self::baseUrl('types'));
            exit;
        }

        $db->delete_query('af_kb_types', 'id='.$id);
        flash_message('Тип удалён.', 'success');
        admin_redirect(self::baseUrl('types'));
        exit;
    }

    private static function deleteKind(): void
    {
        global $db;

        verify_post_check((string)($_GET['my_post_key'] ?? ''));
        $id = (int)($_GET['id'] ?? 0);

        $row = $db->fetch_array($db->simple_select('af_kb_item_kinds', '*', 'id='.$id, ['limit' => 1]));
        if (!$row) {
            admin_redirect(self::baseUrl('kinds'));
            exit;
        }

        $cnt = (int)$db->fetch_field(
            $db->simple_select('af_kb_entries', 'COUNT(*) AS cnt', "item_kind='".$db->escape_string((string)$row['kind_key'])."'"),
            'cnt'
        );

        if ($cnt > 0) {
            flash_message('Нельзя удалить: есть item-записи с этим kind.', 'error');
            admin_redirect(self::baseUrl('kinds'));
            exit;
        }

        $db->delete_query('af_kb_item_kinds', 'id='.$id);
        flash_message('Подтип удалён.', 'success');
        admin_redirect(self::baseUrl('kinds'));
        exit;
    }
}
