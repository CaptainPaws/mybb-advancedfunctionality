<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

final class BuildPanel
{
    public static function render(object $db, object $mybb, int $family, string $form): void
    {
        $p = TABLE_PREFIX.'af_atf_';
        $last = null;
        if ($db->table_exists('af_atf_publications')) {
            $last = $db->fetch_array($db->write_query("SELECT generation,operation_id,previous_operation
                FROM {$p}publications WHERE family_id={$family} ORDER BY generation DESC LIMIT 1"));
        }
        $generation = (int)($last['generation'] ?? 0);
        $requested = max(0, $mybb->get_input('result', \MyBB::INPUT_INT));
        $snapshot = $mybb->get_input('snapshot', \MyBB::INPUT_INT);
        $rows = $db->write_query("SELECT f.slug,f.portable_id,o.input_digest,o.id,o.kind,o.state,o.actor,o.progress,o.diagnostic_id,o.updated_at,o.attempts,o.journal,r.revision_no,
            a.build_hash,a.manifest_digest,a.css_digest,c.actor AS reviewer FROM {$p}operations o
            JOIN {$p}family_revisions r ON o.target=r.id
            JOIN {$p}families f ON f.id=r.family_id
            LEFT JOIN {$p}build_artifacts a ON a.operation_id=o.id AND a.snapshot_id=r.id AND a.input_digest=o.input_digest
            LEFT JOIN {$p}build_acceptances c ON c.operation_id=o.id AND c.build_hash=a.build_hash
            WHERE o.kind IN ('compile_snapshot','compile_preview') AND r.family_id={$family} ORDER BY (o.id={$requested}) DESC,o.id DESC LIMIT 50", true);
        if (!$rows) {
            echo '<p role="alert">Не удалось прочитать результаты. Проверьте схему операций Studio.</p>';
            return;
        }
        $accept = StudioV1::allowed('accept');
        $publish = StudioV1::allowed('publish');
        $rollback = StudioV1::allowed('rollback');
        echo '<details open><summary>Сборки · поколение '.$generation.'</summary>';
        while ($row = $db->fetch_array($rows)) {
            $id = (int)$row['id'];
            $preview = $row['kind'] === 'compile_preview';
            $hash = UI::e((string)$row['build_hash']);
            echo $form.'><input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">
                <input type="hidden" name="operationKind" value="'.($preview ? 'compile_preview' : 'compile_snapshot').'">
                <input type="hidden" name="operationId" value="'.$id.'">
                <input type="hidden" name="buildHash" value="'.$hash.'">
                <input type="hidden" name="expectedGeneration" value="'.$generation.'">
                <p>#'.$id.' · ревизия '.(int)$row['revision_no'].' · '.UI::e($row['state']).' · '.(int)$row['progress'].'%
                · '.UI::e($row['diagnostic_id']).'</p>';
            $steps = json_decode($row['journal'], true, 16);
            $code = $steps ? (end($steps)['code'] ?? '') : '';
            if ($code || $row['state'] === 'failed') {
                echo '<p role="alert">'.UI::e($code ?: 'atf.lease_expired').' · попыток '.(int)$row['attempts']
                    .' · проверьте журнал задачи по идентификатору диагностики и доступ worker к закрытому хранилищу.</p>';
            }
            if (in_array($row['state'], ['queued','running'], true) && (int)$row['updated_at'] < time()-300) {
                echo '<p role="alert">Нет прогресса более пяти минут. Сверьте последний запуск, очередь и журнал af_atf_operations в MyBB.</p>';
            }
            if (in_array($row['state'], ['queued','running'], true)) {
                echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', [
                    'snapshot'=>$snapshot,'result'=>$id]), 'Обновить состояние #'.$id);
            }
            if ($row['state'] === 'done' && $hash === '') echo '<p role="alert">Результат сборки отсутствует. Проверьте журнал и таблицу артефактов.</p>';
            if ($row['state'] === 'queued' && (int)$row['actor'] === (int)$mybb->user['uid'] && StudioV1::allowed('edit')) {
                echo '<button name="studio_action" value="build.cancel">Отменить сборку</button>';
            }
            if ($row['state'] === 'done' && $hash !== '') {
                echo '<code>'.$hash.'</code> ';
                if ($preview) echo '<p>Закрытая сборка ATF Base · без каталога · публикация запрещена</p>';
                if ($requested === $id && StudioV1::allowed('preview')) {
                    require_once dirname(__DIR__).'/Build/ArtifactVerifier.php';
                    try {
                        $verified = (new \ATF\Build\ArtifactVerifier(\ATF\Infrastructure\Storage::configured()))->verify($row);
                        echo '<p>Манифест и CSS проверены · '.strlen($verified['css']).' байт CSS</p>';
                        $manifest = json_decode($verified['manifest'], true, 64, JSON_THROW_ON_ERROR);
                        foreach ($manifest['resources'] ?? [] as $revision=>$resource) {
                            if (empty($resource['appearance']['layout'])) continue;
                            echo '<details><summary>Шапка #'.(int)$revision.' · размещение блоков AFN</summary>';
                            foreach ($resource['appearance']['layout'] as $size=>$zones) {
                                foreach ($zones as $zone=>$blocks) {
                                    echo '<p>'.UI::e($size.' · '.strtoupper($zone)).'</p><ul>';
                                    foreach ($blocks as $block=>$style) {
                                        echo '<li>'.UI::e($block.' · '.$style['style'].' · ширина '.$style['width']).'</li>';
                                    }
                                    echo '</ul>';
                                }
                            }
                            echo '</details>';
                        }
                        if ($preview) {
                            require_once dirname(__DIR__).'/Frames/Renderer.php';
                            require_once dirname(__DIR__).'/Components/VisualContract.php';
                            $definitions = json_decode($verified['manifest'], true, 64, JSON_THROW_ON_ERROR)['definitions'] ?? [];
                            $frames = $definitions['frames'] ?? [];
                            $entry = $frames['card'] ?? reset($frames);
                            $role = $entry['base']['role'] ?? 'card';
                            $component = \ATF\Components\VisualContract::preview('atf.studio.card','default','default','default');
                            $familyCss = '';
                            if (!empty($entry['base'])) {
                                $family = $entry['base']['family'];
                                $sprite = \ATF\Frames\Geometry::sprite($family)['markup'];
                                if (!hash_equals($entry['spriteDigest'], hash('sha256', $sprite))) {
                                    throw new \DomainException('atf.frame_sprite_changed');
                                }
                                $body = \ATF\Frames\Renderer::compose($entry['base'], $component, $definitions['recipes'][$role] ?? []);
                            } else {
                                $family = af_atf_default_visual_family();
                                $sprite = \ATF\Frames\Geometry::sprite($family)['markup'];
                                $familyCss = \ATF\Frames\Renderer::presetCss($family);
                                $body = \ATF\Frames\Renderer::preset('card', $family, $component);
                            }
                            $commonCss = file_get_contents(dirname(__DIR__, 2).'/assets/studio-visual.css');
                            $document = '<!doctype html><html data-atf-build-family="'.UI::e($row['slug'])
                                .'" data-atf-visual-family="'.UI::e($family).'"><head>'
                                .'<meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; img-src data:; style-src &apos;unsafe-inline&apos;">'
                                .'<style>'.$commonCss.$familyCss.$verified['css'].'body{margin:0;background:var(--atf-color-surface);color:var(--atf-color-text)}'
                                .'</style></head><body class="atf-active">'.$sprite.$body.'</body></html>';
                            echo '<iframe sandbox="" title="Проверенный CSS сборки" srcdoc="'.htmlspecialchars($document, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"></iframe>';
                        }
                        if (StudioV1::allowed('css')) echo '<pre>'.UI::e($verified['css']).'</pre>';
                    } catch (\Throwable $error) {
                        if ($error instanceof \DomainException && $error->getMessage() === 'atf.frame_sprite_changed') {
                            echo '<p role="alert">Спрайт изменился после сборки. Соберите сохранённую ревизию заново.</p>';
                        } else {
                            echo '<p role="alert">Проверка результата не прошла. Проверьте доступность и целостность закрытых файлов.</p>';
                        }
                    }
                } elseif (StudioV1::allowed('preview')) {
                    echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', [
                        'snapshot'=>$mybb->get_input('snapshot', \MyBB::INPUT_INT), 'result'=>$id]), 'Проверить результат');
                }
                if (!$preview && !$row['reviewer'] && $accept) {
                    echo '<label><input type="checkbox" required> Проверены состав, отображение и доступность этой сборки</label>
                        <button name="studio_action" value="build.accept">Подтвердить приёмку</button>';
                } elseif ($row['reviewer']) {
                    echo 'Проверил UID '.(int)$row['reviewer'].' ';
                    if ($id === (int)($last['operation_id'] ?? 0)) echo 'Активная сборка';
                    elseif ($rollback && $id === (int)($last['previous_operation'] ?? 0)) {
                        echo '<button name="studio_action" value="build.rollback">Вернуть предыдущую сборку</button>';
                    } elseif ($publish) echo '<button name="studio_action" value="build.publish">Опубликовать</button>';
                }
            }
            echo '</form>';
        }
        echo '</details>';
    }
}
