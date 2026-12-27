<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_advancedrules_upgrade(): bool
{
    global $db, $lang;

    // Preserve the legacy tables as the source for the initial Rules snapshot.
    if (!$db->table_exists('af_rules_categories')) {
        $db->write_query("
            CREATE TABLE ".TABLE_PREFIX."af_rules_categories (
              id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              title VARCHAR(255) NOT NULL,
              description TEXT NULL,
              disporder INT UNSIGNED NOT NULL DEFAULT 1
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }
    if (!$db->field_exists('description', 'af_rules_categories')) {
        $db->write_query("
            ALTER TABLE ".TABLE_PREFIX."af_rules_categories
            ADD COLUMN description TEXT NULL AFTER title
        ");
    }

    if (!$db->table_exists('af_rules_items')) {
        $db->write_query("
            CREATE TABLE ".TABLE_PREFIX."af_rules_items (
              id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              cid INT UNSIGNED NOT NULL,
              title VARCHAR(255) NOT NULL,
              body TEXT NOT NULL,
              disporder INT UNSIGNED NOT NULL DEFAULT 1,
              FOREIGN KEY (cid) REFERENCES ".TABLE_PREFIX."af_rules_categories(id)
                ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }

    af_load_addon_lang('advancedrules', true);
    $gid = af_advancedrules_ensure_group(
        'af_advancedrules',
        $lang->af_advancedrules_group ?? 'AF: Правила',
        $lang->af_advancedrules_group_desc ?? 'Настройки внутреннего аддона «Правила».'
    );

    af_advancedrules_ensure_setting($gid, 'af_advancedrules_enabled',
        $lang->af_advancedrules_enabled ?? 'Включить страницу правил',
        $lang->af_advancedrules_enabled_desc ?? 'Да/Нет',
        'yesno', '1', 1
    );
    af_advancedrules_ensure_setting($gid, 'af_advancedrules_nav_text',
        $lang->af_advancedrules_nav_text ?? 'Название ссылки в меню',
        $lang->af_advancedrules_nav_text_desc ?? 'По умолчанию «Правила».',
        'text', af_advancedrules_t('rules_tab'), 2
    );
    af_advancedrules_ensure_setting($gid, 'af_advancedrules_nav_where',
        $lang->af_advancedrules_nav_where ?? 'CSS-селектор контейнера меню',
        $lang->af_advancedrules_nav_where_desc ?? 'По умолчанию ul.menu.top_links',
        'text', 'ul.menu.top_links', 3
    );

    if (!$db->table_exists('af_rules_documents')) {
        $db->write_query("CREATE TABLE ".TABLE_PREFIX."af_rules_documents (
            document VARCHAR(8) NOT NULL PRIMARY KEY,
            revision INT UNSIGNED NOT NULL DEFAULT 1,
            draft MEDIUMTEXT NOT NULL,
            published MEDIUMTEXT NOT NULL,
            `previous` MEDIUMTEXT NULL,
            updated_at INT UNSIGNED NOT NULL DEFAULT 0,
            updated_by INT UNSIGNED NOT NULL DEFAULT 0,
            published_at INT UNSIGNED NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    foreach (['revision','draft','published','previous','updated_at','updated_by','published_at'] as $column) {
        if (!$db->field_exists($column, 'af_rules_documents')) return false;
    }
    foreach (['rules', 'faq'] as $type) {
        if (af_advancedrules_read($type, true)) continue;
        $snapshot = ['title'=>'', 'description'=>'', 'enabled'=>true,
            'next_category'=>1, 'next_item'=>1, 'categories'=>[], 'items'=>[]];
        if ($type === 'rules') {
            $categories = $db->simple_select('af_rules_categories');
            while ($row = $db->fetch_array($categories)) {
                $id = (int)$row['id'];
                $snapshot['categories'][$id] = [
                    'title'=>$row['title'], 'description'=>(string)$row['description'],
                    'parent'=>0, 'order'=>(int)$row['disporder'],
                ];
                $snapshot['next_category'] = max($snapshot['next_category'], $id + 1);
            }
            $items = $db->simple_select('af_rules_items');
            while ($row = $db->fetch_array($items)) {
                $id = (int)$row['id'];
                $snapshot['items'][$id] = [
                    'title'=>$row['title'], 'body'=>$row['body'],
                    'category'=>(int)$row['cid'], 'order'=>(int)$row['disporder'],
                ];
                $snapshot['next_item'] = max($snapshot['next_item'], $id + 1);
            }
        }
        af_advancedrules_validate($snapshot);
        $json = $db->escape_string(af_advancedrules_encode($snapshot, true));
        // A repeated or overlapping upgrade must never replace an existing draft.
        $db->write_query("INSERT INTO ".TABLE_PREFIX."af_rules_documents (document, draft, published)
            VALUES ('{$type}', '{$json}', '{$json}') ON DUPLICATE KEY UPDATE document=document");
        if (!af_advancedrules_read($type, true)) return false;
    }

    // Explicit ACP sync uses AF's seed parser and master writer, preserving
    // the legacy rules_* entries and all theme-specific template overrides.
    $templates = af_parse_templates_bundle((string)file_get_contents(__DIR__.'/templates/document.seed'));
    if (!isset($templates['rules_document'])) return false;
    if (!$db->fetch_field($db->simple_select('templategroups', 'gid', "prefix='rules'"), 'gid')) {
        $db->insert_query('templategroups', ['prefix'=>'rules', 'title'=>'Rules Templates']);
    }
    af_upsert_master_template('rules_document', $templates['rules_document']);
    if (function_exists('rebuild_settings')) rebuild_settings();
    return true;
}

function af_advancedrules_install(): bool { return af_advancedrules_upgrade(); }
function af_advancedrules_activate(): bool { return af_advancedrules_upgrade(); }
function af_advancedrules_deactivate(): void {}
function af_advancedrules_uninstall(): void
{
    // AF-MNT retains content, revisions and settings for a later reinstall.
}

function af_advancedrules_ensure_group(string $name, string $title, string $desc): int
{
    global $db;
    $q = $db->simple_select('settinggroups','gid',"name='".$db->escape_string($name)."'", ['limit'=>1]);
    $gid = (int)$db->fetch_field($q, 'gid');
    if ($gid) return $gid;

    $max = $db->fetch_field($db->simple_select('settinggroups','MAX(disporder) AS m'), 'm');
    $disp = (int)$max + 1;

    $db->insert_query('settinggroups', [
        'name'        => $db->escape_string($name),
        'title'       => $db->escape_string($title),
        'description' => $db->escape_string($desc),
        'disporder'   => $disp,
        'isdefault'   => 0
    ]);
    return (int)$db->insert_id();
}

function af_advancedrules_ensure_setting(int $gid, string $name, string $title, string $desc, string $type, string $value, int $order): void
{
    global $db;
    $q = $db->simple_select('settings','sid',"name='".$db->escape_string($name)."'");
    $sid = (int)$db->fetch_field($q, 'sid');

    $row = [
        'name'        => $db->escape_string($name),
        'title'       => $db->escape_string($title),
        'description' => $db->escape_string($desc),
        'optionscode' => $db->escape_string($type),
        'value'       => $db->escape_string($value),
        'disporder'   => $order,
        'gid'         => $gid
    ];

    if ($sid) {
        unset($row['value']);
        $db->update_query('settings', $row, "sid=".$sid);
    } else {
        $db->insert_query('settings', $row);
    }
}
