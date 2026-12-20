<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_Adaptivethemeframework as Admin;
use AF_Admin_UI as UI;
use ATF\Tokens\Resolver;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Tokens/Resolver.php';

final class Workspace
{
    private static function luminance(string $color): ?float
    {
        if (strlen($color) !== 7) return null;
        $sum = 0;
        foreach ([0.2126, 0.7152, 0.0722] as $i=>$factor) {
            $x = hexdec(substr($color, 1 + 2 * $i, 2)) / 255;
            $sum += $factor * ($x <= 0.04045 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4);
        }
        return $sum;
    }

    private static function defaults(object $db, array $selected, object $data, string $form, string $hidden): void
    {
        if (StudioV1::allowed('assets') && defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
            require_once dirname(__DIR__).'/Assets/Catalog.php';
            require_once dirname(__DIR__).'/Assets/Compatibility.php';
            $catalog = new \ATF\Assets\Catalog($db);
            $matrix = (new \ATF\Assets\Compatibility($catalog))->matrix((int)$selected['family_id'], true);
            echo $form.'>'.$hidden.'<fieldset><legend>Комплект по умолчанию</legend>';
            foreach (['palette'=>'Палитра','background'=>'Фон','header'=>'Шапка'] as $role=>$label) {
                echo '<label>'.$label.' <select required name="'.$role.'Revision"><option value="">Выберите ресурс</option>';
                foreach ($matrix as $revision=>$entry) {
                    if (!$entry['selectable'] || $entry['role'] !== $role) continue;
                    $active = ($data->defaults->$role ?? null) === $revision ? ' selected' : '';
                    echo '<option value="'.$revision.'"'.$active.'>'.UI::e($entry['slug']).' · #'.$revision.'</option>';
                }
                echo '</select></label> ';
            }
            echo $selected['origin'] === 'system'
                ? '<button name="studio_action" value="build.system">Собрать новый системный снимок</button>'
                : '<button name="studio_action" value="families.defaults">Сохранить комплект</button>';
            echo '</fieldset></form>';
        }
    }

    public static function render(object $db, object $mybb): void
    {
        if (!StudioV1::allowed('view')) return;
        if (!defined('ATF_STUDIO_SCHEMA_ENABLED') || ATF_STUDIO_SCHEMA_ENABLED !== true) {
            echo '<p role="alert">Схема отключена. Проверьте ATF_STUDIO_SCHEMA_ENABLED в конфигурации.</p>';
            return;
        }
        require_once dirname(__DIR__).'/Infrastructure/StudioSchema.php';
        $security = StudioV1::allowed('security');
        if ($security && $mybb->request_method === 'post' && $mybb->get_input('studio_action') === 'studio.upgrade'
            && $mybb->get_input('my_post_key') !== '' && verify_post_check($mybb->get_input('my_post_key'), true)) {
            try {
                if (!af_atf_studio_upgrade()) throw new \RuntimeException();
                echo '<p role="status">Схема и регистрация задачи обновлены. Проверьте состояние очереди.</p>';
            } catch (\AF_Task_Sync_Failure $error) {
                echo '<p role="alert">Синхронизация MyBB Tasks · '.UI::e($error->getMessage()).'</p>';
            } catch (\Throwable $error) {
                echo '<p role="alert">Обновление не завершено. Проверьте права CREATE, InnoDB и поддержку JSON.</p>';
            }
        }
        echo '<p>ATF '.UI::e(AF_ADAPTIVETHEMEFRAMEWORK_VERSION).' · закрытая рабочая область · публикация и Trusted JS недоступны.</p>';
        if ($security) {
            echo '<form method="post" action="'.UI::e(Admin::url('studio')).'">
                <input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">
                <button name="studio_action" value="studio.upgrade">Обновить схему Studio и задачу MyBB</button></form>';
        }
        require_once dirname(__DIR__).'/Infrastructure/QueueReadiness.php';
        $missing = \ATF\Infrastructure\StudioSchema::missing($db);
        $queue = \ATF\Infrastructure\QueueReadiness::inspect($db, $missing);
        echo '<section class="af-acp-panel"><strong>Очередь af_atf_operations</strong>';
        echo '<p>Задача MyBB · '.($queue['enabled'] ? 'включена' : 'отключена или недоступна').'</p>'
            .'<p>ATF_STUDIO_WORKER_ENABLED в ACP · '.UI::e($queue['flag']).'</p>'
            .'<p>Чтение очереди обработчиком · '.($queue['read'] ? gmdate('Y-m-d H:i:s', $queue['read']).' UTC' : 'нет подтверждения').'</p>'
            .'<p>Обработчик · '.($queue['issues'] ? 'не готов или готовность не подтверждена' : 'готов к обработке очереди').'</p>';
        foreach ($queue['issues'] as $issue) echo '<p role="alert">'.UI::e($issue).'</p>';
        if (!$queue['issues']) echo '<p>Предварительные проверки пройдены. Результат появится после обработки MyBB.</p>';
        echo '<p>Последний запуск · '.($queue['last'] ? gmdate('Y-m-d H:i', $queue['last']).' UTC' : 'нет данных')
            .' · следующий · '.($queue['next'] ? gmdate('Y-m-d H:i', $queue['next']).' UTC' : 'нет данных').'</p>';
        if ($security) echo UI::link('index.php?module=tools-tasks', 'Диспетчер задач MyBB');
        echo '</section>';
        if ($missing) {
            echo '<p role="alert">Отсутствуют или несовместимы элементы схемы Studio ('.count($missing).'). '
                .($security ? 'Обновление выше добавляет таблицы. Для существующих проверьте столбцы и InnoDB. '.UI::e(implode(', ', $missing)) : 'Обратитесь к администратору с правом ATF Studio · Manage security.').'</p>';
            return;
        }
        echo '<p>Таблицы Studio доступны. Права · '.UI::e(implode(', ', array_filter(
            ['view','create','edit','preview','assets','templates','css','security','import','export'], [StudioV1::class,'allowed']))).'</p>';
        $p = TABLE_PREFIX;
        $requested = max(0, $mybb->get_input('snapshot', \MyBB::INPUT_INT));
        $rows = $db->write_query("SELECT r.id,r.family_id,r.revision_no,r.edit_version,r.state,f.slug,f.name,f.origin
            FROM {$p}af_atf_family_revisions r JOIN {$p}af_atf_families f ON f.id=r.family_id
            ORDER BY (r.id={$requested}) DESC,(r.state='draft') DESC,r.updated_at DESC,r.id DESC LIMIT 200", true);
        if (!$rows) throw new \RuntimeException();
        $selected = null;
        echo '<nav class="af-acp-panel" aria-label="Ревизии">';
        while ($row = $db->fetch_array($rows)) {
            echo UI::link(Admin::url('studio', ['snapshot'=>$row['id']]),
                $row['name'].' · '.$row['revision_no'].' · '.$row['state']).' ';
            if ((int)$row['id'] === $mybb->get_input('snapshot', \MyBB::INPUT_INT)) $selected = $row;
        }
        echo '</nav>';
        $hidden = '<input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">';
        foreach (['source'=>'slug','revision'=>'revision_no','expectedVersion'=>'edit_version'] as $key=>$field) {
            $hidden .= '<input type="hidden" name="'.$key.'" value="'.UI::e((string)($selected[$field] ?? '')).'">';
        }
        $form = '<form class="af-acp-panel" method="post" action="'.UI::e(Admin::url('studio_v1', ['snapshot'=>$requested])).'"';
        if (StudioV1::allowed('security')) {
            if ($db->table_exists('af_atf_backups')) {
                echo '<details><summary>Studio Backup · закрытые снимки</summary>';
                if (StudioV1::allowed('export')) echo $form.'>'.$hidden.'<button name="studio_action" value="backup.create">Создать снимок</button></form>';
                $copies = $db->write_query("SELECT b.digest,b.created_at FROM {$p}af_atf_backups b
                    JOIN {$p}af_atf_operations o ON o.id=b.operation_id AND o.state='done' ORDER BY b.operation_id DESC LIMIT 20");
                while ($copy = $db->fetch_array($copies)) echo '<p>'.gmdate('Y-m-d H:i', (int)$copy['created_at']).' UTC · '.UI::e($copy['digest']).'</p>';
                if (($selected['state'] ?? '') === 'draft' && StudioV1::allowed('edit') && StudioV1::allowed('assets')) {
                    echo $form.'>'.$hidden.'<label>SHA-256 снимка <input name="digest" required pattern="[a-f0-9]{64}"></label>
                        <button name="studio_action" value="backup.restore">Заменить выбранный черновик из снимка</button></form>';
                }
                echo '</details>';
            }
            echo '<details><summary>Миграция</summary>';
            echo UI::link(Admin::url('studio_v1', ['studio_action'=>'migration.plan']), 'Рассчитать план без записи');
            echo $form.'>'.$hidden.'<label>SHA-256 источника <input name="sourceDigest" required pattern="[a-f0-9]{64}"></label>
                <button name="studio_action" value="migration.snapshot">M1 · Закрытый снимок</button>';
            if (StudioV1::allowed('create')) echo '<button name="studio_action" value="migration.seed">M2 · Семейства</button>';
            if (StudioV1::allowed('assets')) echo '<button name="studio_action" value="migration.library">M3 · Следующий ресурс</button>';
            echo '<button name="studio_action" value="migration.preferences">M4 · Следующая группа пользователей</button></form>';
            if ($db->table_exists('af_atf_migrations')) {
                $runs = $db->write_query("SELECT source_digest,step,state,position_id FROM {$p}af_atf_migrations
                    ORDER BY updated_at DESC LIMIT 20", true);
                while ($runs && ($run = $db->fetch_array($runs))) {
                    echo '<p>'.UI::e(implode(' · ', $run)).'</p>';
                }
            }
            if ($db->table_exists('af_atf_migration_events')) {
                echo '<details><summary>Последние 40 событий миграции</summary>';
                $events = $db->write_query("SELECT attempt,step,state,diagnostic,position_id,source_digest
                    FROM {$p}af_atf_migration_events ORDER BY id DESC LIMIT 40", true);
                while ($events && ($event = $db->fetch_array($events))) {
                    echo '<p>'.UI::e(implode(' · ', $event)).'</p>';
                }
                echo '</details>';
            }
            echo '</details>';
        }
        if (StudioV1::allowed('create')) {
            echo $form.'>'.$hidden.'<fieldset><legend>Новое семейство</legend>
                <label>Имя <input name="name" maxlength="191" required></label>
                <label>Идентификатор <input name="slug" required></label>
                <select name="studio_action" aria-label="Источник"><option value="families.create">ATF Base</option>';
            if ($selected) {
                echo '<option value="families.clone">Копия выбранной ревизии</option>';
                if ($selected['state'] !== 'draft') echo '<option value="families.inherit">Наследовать ревизию</option>';
            }
            echo '</select> <button>Создать черновик</button></fieldset></form>';
        }
        $view = null;
        if ($selected && (StudioV1::allowed('preview') || StudioV1::allowed('edit'))) {
            require_once dirname(__DIR__).'/Infrastructure/FamilyStore.php';
            $view = (new \ATF\Infrastructure\FamilyStore($db))->inspect($selected['slug'],
                (int)$selected['revision_no'], (int)$selected['edit_version']);
        }
        if (StudioV1::allowed('preview')) {
            require_once __DIR__.'/Playground.php';
            Playground::render($mybb, (int)($selected['id'] ?? 0), $view);
        }
        if ($selected) {
            require_once __DIR__.'/BuildPanel.php';
            BuildPanel::render($db, $mybb, (int)$selected['family_id'], $form);
        }
        if ($selected && StudioV1::allowed('assets') && defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
            require_once __DIR__.'/AssetManager.php';
            AssetManager::render($db, $mybb, (int)$selected['family_id'], $form);
        }
        if ($selected && StudioV1::allowed('export')) {
            echo $form.'>'.$hidden.'<fieldset><legend>Экспорт сохранённой ревизии</legend>
                <select name="packageType" aria-label="Пакет"><option value="palette">Палитра</option>
                <option value="family">Семейство · снимок оформления</option></select>
                <label>Автор <input name="author" required></label>
                <label>Лицензия <input name="license" required></label>
                <label>Версия <input name="version" value="1.0.0" required></label>
                <button name="studio_action" value="package.palette">Сформировать .atftheme</button></fieldset></form>';
        }
        if ($selected && StudioV1::enabled('expert_mode_enabled')) {
            require_once __DIR__.'/Expert.php';
            Expert::render($db, $selected, $form, $hidden, $view['resolved'] ?? null);
        }
        if ($selected && StudioV1::allowed('edit') && ($selected['state'] === 'draft'
            || ($selected['origin'] === 'system' && StudioV1::allowed('security')))) {
            self::defaults($db, $selected, $view['config'], $form, $hidden);
        }
        if (StudioV1::allowed('import') && StudioV1::allowed('edit')) {
            $paletteTarget = $selected && $selected['state'] === 'draft';
            if ($db->table_exists('af_atf_family_imports') && $db->table_exists('af_atf_palette_imports')) {
                $imports = $db->write_query("SELECT i.*,f.slug FROM (
                    SELECT family_id,manifest,digest,created_at,1 AS revision_no,0 AS edit_version FROM {$p}af_atf_family_imports
                    UNION ALL
                    SELECT family_id,manifest,digest,created_at,revision_no,edit_version FROM {$p}af_atf_palette_imports
                ) i JOIN {$p}af_atf_families f ON f.id=i.family_id
                ORDER BY i.created_at DESC,i.family_id DESC,i.revision_no DESC,i.edit_version DESC LIMIT 100");
                echo '<details><summary>Локальный каталог · последние 100 импортов</summary><ol>';
                while ($item = $db->fetch_array($imports)) {
                    $meta = json_decode($item['manifest'], true, 16, JSON_THROW_ON_ERROR);
                    echo '<li>'.UI::e(implode(' · ', [$meta['name'], $meta['version'], $meta['type'], $meta['mode'],
                        $meta['author'], $meta['license'], 'Зависимостей '.count($meta['dependencies']),
                        $item['slug'].' #'.$item['revision_no'], gmdate('Y-m-d H:i', (int)$item['created_at']).' UTC'])).
                        '<br><code>'.UI::e($meta['id'].' / '.$item['digest']).'</code></li>';
                }
                echo '</ol></details>';
            }
            echo $form.' enctype="multipart/form-data">'.$hidden.'<fieldset><legend>Импорт пакета</legend>
                <label>Новый идентификатор для копии семейства <input name="slug"></label>
                <input name="package" type="file" accept=".atftheme" required>
                <button name="studio_action" value="package.inspect">Проверить без записи</button>
                <label>SHA-256 проверенного архива <input name="digest" maxlength="64"></label>
                <button name="studio_action" value="package.apply">'.($paletteTarget
                    ? 'Применить палитру или создать копию семейства' : 'Создать копию семейства').'</button></fieldset></form>';
        }
        if (!$selected || $selected['state'] !== 'draft' || !StudioV1::allowed('edit')) return;
        $data = $view['config'];
        $tokens = $view['tokens'];
        Admin::asset('studio-workspace.js');
        echo $form.' data-atf-draft>'.$hidden.'<input type="hidden" name="studio_action" value="families.edit">
            <label>Имя <input name="name" required maxlength="191" value="'.UI::e($data->name).'"></label>
            <button type="button" data-back>Отменить</button> <button type="button" data-forward>Повторить</button>
            <button>Сохранить</button> <output aria-live="polite">Сохранено</output>
            <fieldset><legend>Easy · Цвета</legend>';
        foreach (Resolver::core() as $key=>$rule) {
            $group = $rule['level'] === 'semantic' ? 'family' : $rule['level'];
            $value = $data->tokens->{$group}->{$key} ?? null;
            if (is_object($value)) $value = $value->ref ?? null;
            echo '<p><label>'.UI::e($key).' <input data-token="'.UI::e($key).'" value="'.UI::e((string)$value).'"
                placeholder="Наследовать"></label> <button type="button" data-reset>Сбросить</button></p>';
        }
        echo '</fieldset><details><summary>Advanced · Сохранённые токены до применения палитры</summary>
            <table><thead><tr><th>Токен</th><th>Тип</th><th>Значение</th><th>Источник</th>
            <th>Зависимые токены</th><th>Допустимые ссылки</th></tr></thead><tbody>';
        foreach (Resolver::core() as $key=>$rule) {
            echo '<tr>';
            foreach ([$key, $rule['type'], $tokens['values'][$key], $tokens['origins'][$key],
                implode(', ', $tokens['dependents'][$key] ?? []), implode(', ', $rule['references'])] as $cell) {
                echo '<td>'.UI::e($cell).'</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></details>';
        if (StudioV1::enabled('expert_mode_enabled') && StudioV1::allowed('templates')) {
            echo '<details data-atf-json><summary>Expert · JSON токенов</summary>
                <textarea aria-label="Значения токенов" rows="14" cols="70"></textarea>
                <button type="button" data-apply>Применить к черновику</button>
                <button type="button" data-read>Загрузить из формы</button>
                <output aria-live="polite"></output></details>';
        }
        echo '</form>';
        echo '<details><summary>Контраст сохранённых цветов до наложения палитры</summary>';
        foreach ([['text','surface'], ['text-muted','surface'], ['accent-contrast','accent']] as [$fg,$bg]) {
            $a = self::luminance($tokens['values']['color.'.$fg]);
            $b = self::luminance($tokens['values']['color.'.$bg]);
            echo '<p>'.$fg.' / '.$bg.' · ';
            if ($a === null || $b === null) echo 'Требуется проверка с учётом прозрачности';
            else {
                $ratio = (max($a,$b) + 0.05) / (min($a,$b) + 0.05);
                echo number_format($ratio, 2).' ∶ 1'.($ratio < 4.5 ? ' · Низкий контраст обычного текста' : '');
            }
            echo '</p>';
        }
        echo '</details>';
        if (StudioV1::allowed('assets')) {
            echo '<details><summary>Локальные шрифты Advanced Editor</summary>'
                .UI::link(Admin::url('studio_fonts'), 'Проверить начертания и покрытие RU/EN');
            foreach (['body','heading','decorative','mono','game'] as $role) {
                $font = $view['resolved']->defaults->fonts->$role ?? null;
                echo $form.'>'.$hidden.'<input type="hidden" name="role" value="'.$role.'">
                    <label>'.$role.' · ID <input name="fontId" size="66" required pattern="[a-f0-9]{64}" value="'.UI::e($font->id ?? '').'"></label>
                    <button name="studio_action" value="fonts.assign">Закрепить текущий файл</button>
                    <button formnovalidate name="studio_action" value="fonts.reset">Вернуть наследование</button>';
                if ($font) echo '<p>SHA-256 · '.UI::e($font->sha256).'</p>';
                echo '</form>';
            }
            echo '</details>';
        }
        require_once __DIR__.'/RecipeEditor.php';
        RecipeEditor::render($data, $form, $hidden);
        require_once dirname(__DIR__).'/Components/Layout.php';
        foreach (\ATF\Components\VisualContract::catalog() as $component=>$entry) {
            $contract = $entry['contract'];
            if ($contract['criticality'] === 'protected') {
                echo '<p>'.UI::e($component).' · '.UI::e($entry['route']).' · защищённая разметка</p>';
                continue;
            }
            if (!$entry['active'] || $contract['type'] === 'primitive') continue;
            echo '<details><summary>'.UI::e($component).'</summary><ul>';
            foreach ($contract['slots'] as $name=>$slot) {
                echo '<li>'.UI::e($name).' · '.($slot['required'] ? 'обязательный' : 'необязательный').' · ≤ '.$slot['max'].'</li>';
            }
            echo '</ul>';
            foreach (\ATF\Components\Layout::WIDTHS as $width) {
                $rule = $view['resolved']->components->$component->layout->$width ?? null;
                $origin = isset($data->components->$component->layout->$width)
                    ? 'локальное правило' : ($rule ? 'наследуется' : 'без правила');
                echo $form.'>'.$hidden.'<fieldset><legend>'.UI::e($width).' · '.$origin.'</legend>
                    <input type="hidden" name="component" value="'.UI::e($component).'">
                    <input type="hidden" name="width" value="'.UI::e($width).'">';
                foreach (['variant'=>$contract['variants'], 'state'=>$contract['states'],
                    'mode'=>array_merge(['reset'], \ATF\Components\Layout::MODES)] as $key=>$options) {
                    echo '<label>'.$key.' <select name="'.$key.'">';
                    foreach ($options as $value) {
                        echo '<option value="'.UI::e($value).'"'.(($rule->$key ?? null) === $value ? ' selected' : '').'>'
                            .UI::e($value === 'reset' ? 'Сбросить локальное правило' : $value).'</option>';
                    }
                    echo '</select></label> ';
                }
                echo '<label>Промежуток <input type="number" min="0" max="64" name="gap" value="'.(int)($rule->gap ?? 0).'"></label>
                    <label>Колонки <input type="number" min="1" max="6" name="columns" value="'.(int)($rule->columns ?? 1).'"></label>
                    <button name="studio_action" value="families.layout">Применить к черновику</button></fieldset></form>';
            }
            echo '</details>';
        }
        if (empty($queue['issues'])) {
            echo $form.'>'.$hidden.'<p>Сборка из сохранённой ревизии. Без комплекта ресурсов доступна только закрытая сборка ATF Base.</p>
                <button name="studio_action" value="build.compile">Собрать сохранённую версию</button></form>';
        } else echo '<p>Сборка недоступна. Устраните причины в разделе очереди выше.</p>';
    }
}
