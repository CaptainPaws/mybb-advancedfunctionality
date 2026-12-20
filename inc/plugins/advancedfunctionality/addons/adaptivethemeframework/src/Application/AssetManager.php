<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Assets\Catalog;
use ATF\Assets\HeaderAppearance;
use ATF\Tokens\Resolver;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Assets/Catalog.php';
require_once dirname(__DIR__).'/Tokens/Resolver.php';

final class AssetManager
{
    private const TYPES = ['palette'=>'Палитра', 'background'=>'Фон', 'header'=>'Шапка'];

    public static function save(object $db, object $request): array
    {
        $catalog = new Catalog($db);
        $action = $request->get_input('studio_action');
        if ($action === 'collection.add') {
            $collection = $request->get_input('collectionId', \MyBB::INPUT_INT);
            $catalog->collect($collection, $request->get_input('resourceId', \MyBB::INPUT_INT));
            return ['collectionId'=>$collection];
        }
        $type = $request->get_input('type');
        if ($action !== 'collection.create' && !isset(self::TYPES[$type])) throw new DomainException('atf.resource_role');
        if ($action === 'asset.create' || $action === 'collection.create') {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
            $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
            if ($action === 'collection.create') {
                return ['collectionId'=>$catalog->collection($uuid, $request->get_input('name'))];
            }
            return ['resourceId'=>$catalog->create($uuid, $request->get_input('slug'), $type, 'adaptivethemeframework')];
        }
        $id = $request->get_input('resourceId', \MyBB::INPUT_INT);
        $version = $request->get_input('resourceVersion', \MyBB::INPUT_INT);
        $p = TABLE_PREFIX;
        $row = $db->fetch_array($db->write_query("SELECT type FROM {$p}af_atf_resources WHERE id={$id}"));
        if (!$row || $row['type'] !== $type) throw new DomainException('atf.resource_role');
        $passport = ['schemaVersion'=>1, 'description'=>$request->get_input('description'), 'tags'=>[], 'dependencies'=>[]];
        foreach (['name','author','license','source'] as $key) $passport[$key] = $request->get_input('asset_'.$key);
        if ($type === 'background') {
            $revision = $catalog->admitMedia($id, $version, $request->get_input('mediaId', \MyBB::INPUT_INT),
                (int)$request->user['uid'], $passport);
        } else {
            if ($type === 'header') {
                $live = HeaderAppearance::published();
                $passport['afnRevision'] = $live['revision'] ?? '';
                HeaderAppearance::project($live, $passport['afnRevision']);
            } else {
                foreach (Resolver::core() as $key=>$rule) {
                    if (in_array('palette', $rule['scopes'], true)) {
                        $passport['colors'][$key] = $request->get_input(str_replace('.', '_', $key));
                    }
                }
                require_once dirname(__DIR__).'/Assets/Compatibility.php';
                \ATF\Assets\Compatibility::palette($passport['colors'], [], 0);
            }
            $revision = $catalog->append($id, $version, $passport);
        }
        return ['revisionId'=>$revision];
    }

    public static function render(object $db, object $request, int $family, string $form): void
    {
        $token = '<input type="hidden" name="my_post_key" value="'.UI::e($request->post_code).'">';
        $p = TABLE_PREFIX;
        $actor = (int)$request->user['uid'];
        echo '<details><summary>Каталог ресурсов</summary>'.$form.'>'.$token.'
            <label>Идентификатор <input name="slug" required></label><select name="type" aria-label="Тип">';
        foreach (self::TYPES as $type=>$label) echo '<option value="'.$type.'">'.$label.'</option>';
        echo '</select><button name="studio_action" value="asset.create">Создать ресурс</button></form>';
        if (defined('ATF_MEDIA_ENABLED') && ATF_MEDIA_ENABLED === true) {
            echo $form.' enctype="multipart/form-data">'.$token.'
                <input type="file" name="media" required accept="image/png,image/jpeg,image/webp,image/avif,image/svg+xml">
                <details><summary>Кадрирование растра при первой загрузке</summary>
                <p>Оба размера 0 сохраняют исходный размер. Увеличение запрещено. Точка фокуса указана в процентах.</p>
                <label>Ширина <input name="cropWidth" type="number" min="0" max="4096" value="0" required></label>
                <label>Высота <input name="cropHeight" type="number" min="0" max="4096" value="0" required></label>
                <label>X <input name="focusX" type="number" min="0" max="100" value="50" required></label>
                <label>Y <input name="focusY" type="number" min="0" max="100" value="50" required></label>
                <label>Качество WebP <input name="quality" type="number" min="30" max="100" value="88" required></label></details>
                <button name="studio_action" value="media.submit">Отправить изображение в карантин</button></form>';
        } else {
            echo '<p>Загрузки закрыты. После проверки хранилища и кодеков проверьте ATF_MEDIA_ENABLED в ACP и задаче.</p>';
        }
        $jobs = $db->write_query("SELECT id,target,state,diagnostic_id FROM {$p}af_atf_operations
            WHERE actor={$actor} AND kind IN ('raster','svg_inspect') ORDER BY id DESC LIMIT 20", true);
        while ($jobs && ($job = $db->fetch_array($jobs))) {
            echo '<p>Загрузка #'.(int)$job['target'].' · операция #'.(int)$job['id'].' · '.UI::e($job['state'])
                .' · '.UI::e($job['diagnostic_id']).'</p>';
        }
        $svg = $db->write_query("SELECT id,state FROM {$p}af_atf_media WHERE actor={$actor}
            AND mime='image/svg+xml' ORDER BY id DESC LIMIT 30", true);
        while ($svg && ($row = $db->fetch_array($svg))) {
            $id = (int)$row['id'];
            if ($row['state'] === 'review') {
                echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio_media', ['mediaId'=>$id]), 'SVG #'.$id);
            } elseif (in_array($row['state'], ['isolated','quarantined'], true)) {
                echo $form.'>'.$token.'<input type="hidden" name="mediaId" value="'.$id.'">
                    <button name="studio_action" value="media.reprocess_svg">Повторная проверка SVG #'.$id.'</button></form>';
            }
        }
        $media = $db->write_query("SELECT id FROM {$p}af_atf_media WHERE actor={$actor} AND state='review'
            AND mime<>'image/svg+xml' ORDER BY id DESC LIMIT 50", true);
        $options = '';
        while ($media && ($row = $db->fetch_array($media))) {
            $id = (int)$row['id'];
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio_media', ['mediaId'=>$id]), 'Изображение #'.$id);
            $options .= '<option value="'.$id.'">#'.$id.'</option>';
        }
        echo '<details><summary>Коллекции</summary>'.$form.'>'.$token.'
            <label>Название <input name="name" required maxlength="191"></label>
            <button name="studio_action" value="collection.create">Создать коллекцию</button></form>';
        $collections = $db->write_query("SELECT c.id,c.name,COUNT(i.resource_id) AS members
            FROM {$p}af_atf_collections c LEFT JOIN {$p}af_atf_collection_items i ON i.collection_id=c.id
            GROUP BY c.id,c.name ORDER BY c.id DESC LIMIT 100", true);
        $choices = '';
        $filter = max(0, $request->get_input('collectionId', \MyBB::INPUT_INT));
        $params = ['snapshot'=>$request->get_input('snapshot', \MyBB::INPUT_INT)];
        echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params), 'Все ресурсы');
        while ($collections && ($collection = $db->fetch_array($collections))) {
            $id = (int)$collection['id'];
            $choices .= '<option value="'.$id.'">'.UI::e($collection['name']).'</option>';
            echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+['collectionId'=>$id]),
                $collection['name'].' ('.$collection['members'].')');
        }
        echo '</details>';
        $scope = $filter ? " AND EXISTS (SELECT 1 FROM {$p}af_atf_collection_items ci
            WHERE ci.resource_id=r.id AND ci.collection_id={$filter})" : '';
        $resources = $db->write_query("SELECT r.id,r.slug,r.type,r.origin,MAX(v.revision_no) AS version
            FROM {$p}af_atf_resources r LEFT JOIN {$p}af_atf_resource_revisions v ON v.resource_id=r.id
            WHERE r.state NOT IN ('archived','quarantined') AND r.type IN ('palette','background','header')
            {$scope} GROUP BY r.id,r.slug,r.type,r.origin ORDER BY r.id DESC LIMIT 100", true);
        while ($resources && ($row = $db->fetch_array($resources))) {
            if ($choices !== '') {
                echo $form.'>'.$token.'<input type="hidden" name="resourceId" value="'.(int)$row['id'].'">
                    <label>'.UI::e($row['slug']).' <select name="collectionId">'.$choices.'</select></label>
                    <button name="studio_action" value="collection.add">Добавить в коллекцию</button></form>';
            }
            if ($row['origin'] === 'system') continue;
            $type = $row['type'];
            echo '<details><summary>'.self::TYPES[$type].' · '.UI::e($row['slug']).'</summary>'.$form.'>'.$token.'
                <input type="hidden" name="resourceId" value="'.(int)$row['id'].'">
                <input type="hidden" name="resourceVersion" value="'.(int)$row['version'].'">
                <input type="hidden" name="type" value="'.$type.'">';
            foreach (['name'=>'Название','author'=>'Автор','license'=>'Лицензия','source'=>'Источник'] as $key=>$label) {
                echo '<label>'.$label.' <input name="asset_'.$key.'" maxlength="191" required></label> ';
            }
            if ($type === 'palette') {
                foreach (Resolver::core() as $key=>$rule) {
                    if (!in_array('palette', $rule['scopes'], true)) continue;
                    echo '<label>'.$key.' <input type="color" name="'.str_replace('.', '_', $key).'" value="'.$rule['default'].'"></label>';
                }
            } elseif ($type === 'background') {
                echo '<label>Загрузка <select name="mediaId" required>'.$options.'</select></label>';
            } else echo '<p>Будет закреплена опубликованная ревизия FastNews.</p>';
            echo '<button name="studio_action" value="asset.append">Добавить ревизию</button></form></details>';
        }
        $rows = $db->write_query("SELECT v.id,r.slug,r.type,c.technical,c.reason,c.overrides,c.artistic,c.edit_version FROM {$p}af_atf_resource_revisions v
            JOIN {$p}af_atf_resources r ON r.id=v.resource_id
            LEFT JOIN {$p}af_atf_compatibility c ON c.resource_revision_id=v.id AND c.family_id={$family}
            WHERE r.type IN ('palette','background','header') AND v.status IN ('draft','validated','available')
            {$scope} ORDER BY v.id DESC LIMIT 100", true);
        while ($rows && ($row = $db->fetch_array($rows))) {
            $revision = (int)$row['id'];
            if ($request->get_input('impact', \MyBB::INPUT_INT) === $revision) {
                $impact = (new Catalog($db))->impact($revision);
                echo '<p>Ревизия #'.$revision.' · '.UI::e($impact['status']).' · зависимых ревизий '.(int)$impact['dependents']
                    .' · закреплений '.(int)$impact['pins'].' · коллекций '.(int)$impact['collections']
                    .' · общий файл с другими ревизиями '.(int)$impact['shared'].'</p>';
            } else {
                echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', $params+['impact'=>$revision,'collectionId'=>$filter]),
                    'Связи #'.$revision);
            }
            echo $form.'>'.$token.UI::e($row['slug']).' · #'.(int)$row['id'].'
                <input type="hidden" name="familyId" value="'.$family.'">
                <input type="hidden" name="revisionId" value="'.(int)$row['id'].'">';
            if ($row['edit_version'] === null) {
                echo '<button name="studio_action" value="compatibility.prepare">Проверить совместимость</button>';
            } else {
                if ($row['type'] === 'palette') {
                    echo '<label>Поправки только этого семейства · JSON, например {&quot;color.accent&quot;:&quot;#8fb7ff&quot;}
                        <textarea required name="palettePatch" maxlength="2048">'.UI::e($row['overrides']).'</textarea></label>';
                }
                echo ' · '.UI::e($row['technical'].' · '.$row['artistic'].' · '.$row['reason']).'
                    <input type="hidden" name="expectedVersion" value="'.(int)$row['edit_version'].'">
                    <select name="artistic" required aria-label="Художественное решение"><option value="">Выберите</option>
                    <option>compatible</option><option>incompatible</option><option>unreviewed</option></select>
                    <label>Причина <input name="reason" required maxlength="191"></label>
                    <button name="studio_action" value="compatibility.review">Записать решение</button>';
            }
            echo '</form>';
        }
        echo '</details>';
    }
}
