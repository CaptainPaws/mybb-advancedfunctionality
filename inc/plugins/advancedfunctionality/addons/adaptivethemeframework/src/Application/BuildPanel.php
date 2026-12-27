<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

require_once __DIR__.'/StudioText.php';

final class BuildPanel
{
    public static function controls(object $db, object $request, int $family, bool $published, string $form): void
    {
        require_once dirname(__DIR__).'/Runtime/Activation.php';
        $t = [StudioText::class,'label'];
        $token = '<input type="hidden" name="my_post_key" value="'.UI::e($request->post_code).'">'
            .'<input type="hidden" name="familyId" value="'.$family.'">';
        $visibility = \ATF\Runtime\Activation::state($db,$family);
        echo '<p>'.$t(!$published ? 'build_visibility_unpublished'
            : ($visibility['enabled'] ? 'build_visibility_on' : 'build_visibility_off')).'</p>';
        if ($published && StudioV1::granted('publish')) {
            echo $form.'>'.$token.'<input type="hidden" name="activationVersion" value="'.$visibility['version'].'">'
                .'<input type="hidden" name="activationEnabled" value="'.(int)!$visibility['enabled'].'">'
                .'<button name="studio_action" value="build.visibility">'.$t($visibility['enabled'] ? 'build_hide' : 'build_show')
                .'</button></form>';
        }
        if (!StudioV1::granted('security')) return;
        if (\ATF\Runtime\Activation::override() !== null) {
            echo '<p>'.$t('build_runtime_override').'</p>';
        } else {
            $runtime = \ATF\Runtime\Activation::state($db,0);
            echo $form.'>'.$token.'<input type="hidden" name="activationVersion" value="'.$runtime['version'].'">'
                .'<input type="hidden" name="activationEnabled" value="'.(int)!$runtime['enabled'].'">'
                .'<label><input type="checkbox" name="confirmActivation" value="1" required> '.$t('build_runtime_confirm').'</label> '
                .'<button name="studio_action" value="build.runtime">'.$t($runtime['enabled'] ? 'build_runtime_off' : 'build_runtime_on')
                .'</button></form>';
        }
        if (\ATF\Infrastructure\Storage::usesDatabase()) {
            echo $form.'>'.$token.'<button name="studio_action" value="build.cleanup">'.$t('build_clean_derivatives').'</button></form>';
        }
    }

    public static function render(object $db, object $mybb, int $family, string $form, bool $publication = true): void
    {
        $t = [StudioText::class, 'label'];
        $p = TABLE_PREFIX.'af_atf_';
        $last = null;
        if ($db->table_exists('af_atf_publications')) {
            $last = $db->fetch_array($db->write_query("SELECT generation,operation_id,previous_operation
                FROM {$p}publications WHERE family_id={$family} ORDER BY generation DESC LIMIT 1"));
        }
        $published = [];
        if (!empty($last['generation'])) {
            $history = $db->write_query("SELECT operation_id FROM {$p}publications
                WHERE family_id={$family} AND generation<".(int)$last['generation']." ORDER BY generation DESC LIMIT 50", true);
            while ($history && ($entry = $db->fetch_array($history))) $published[(int)$entry['operation_id']] = true;
        }
        $generation = (int)($last['generation'] ?? 0);
        $requested = max(0, $mybb->get_input('result', \MyBB::INPUT_INT));
        $snapshot = $mybb->get_input('snapshot', \MyBB::INPUT_INT);
        $rows = $db->write_query("SELECT f.slug,f.portable_id,r.id AS snapshot_id,o.input_digest,o.id,o.kind,o.state,o.actor,o.progress,o.diagnostic_id,o.updated_at,o.attempts,o.journal,r.revision_no,
            a.build_hash,a.manifest_digest,a.css_digest,c.actor AS reviewer FROM {$p}operations o
            JOIN {$p}family_revisions r ON o.target=r.id
            JOIN {$p}families f ON f.id=r.family_id
            LEFT JOIN {$p}build_artifacts a ON a.operation_id=o.id AND a.snapshot_id=r.id AND a.input_digest=o.input_digest
            LEFT JOIN {$p}build_acceptances c ON c.operation_id=o.id AND c.build_hash=a.build_hash
            WHERE o.kind IN ('compile_snapshot','compile_preview') AND r.family_id={$family}
            ".($publication ? "AND o.kind='compile_snapshot' AND o.state='done'" : '')."  ORDER BY (o.id={$requested}) DESC,o.id DESC LIMIT 50", true);
        if (!$rows) {
            echo '<p role="note">'.$t('build_load').'</p>';
            return;
        }
        $accept = $publication && StudioV1::allowed('accept');
        $publish = $publication && StudioV1::allowed('publish');
        $rollback = $publication && StudioV1::allowed('rollback');
        echo '<details open><summary>'.$t('build_generation').' '.$generation.'</summary>';
        $count = 0;
        while ($row = $db->fetch_array($rows)) {
            $count++;
            $reviewedPreview = false;
            $scriptReview = [];
            $id = (int)$row['id'];
            $preview = $row['kind'] === 'compile_preview';
            $hash = UI::e((string)$row['build_hash']);
            $steps = json_decode($row['journal'], true, 16);
            $code = $steps ? (end($steps)['code'] ?? '') : '';
            echo $form.'><input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">
                <input type="hidden" name="operationKind" value="'.($preview ? 'compile_preview' : 'compile_snapshot').'">
                <input type="hidden" name="operationId" value="'.$id.'">
                <input type="hidden" name="buildHash" value="'.$hash.'">
                <input type="hidden" name="expectedGeneration" value="'.$generation.'">
                <p>#'.$id.' · '.$t('build_revision').' '.(int)$row['revision_no'].' · '.UI::e(StudioText::state($row['state'])).' · '.(int)$row['progress'].'%</p>
                <details><summary>'.$t('build_tech').'</summary><p>'.$t('build_diagnostic').': '.UI::e($row['diagnostic_id'])
                .($code !== '' ? ' · '.UI::e($code) : '').'</p></details>';
            if ($code || $row['state'] === 'failed') {
                global $lang;
                $key = str_replace('atf.', 'atf_studio_reason_', $code);
                echo '<p role="alert">'.UI::e($lang->{$key} ?? $lang->atf_studio_reason_build_failed ?? 'atf.build_failed').' · '.$t('build_attempts').' '.(int)$row['attempts']
                    .' · '.$t('build_worker').'</p>';
            }
            if (in_array($row['state'], ['queued','running'], true) && (int)$row['updated_at'] < time()-300) {
                echo '<p role="alert">'.$t('build_progress').'</p>';
            }
            if (in_array($row['state'], ['queued','running'], true)) {
                echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', [
                    'snapshot'=>$snapshot,'result'=>$id]), StudioText::raw('build_refresh').$id);
            }
            if ($row['state'] === 'done' && $hash === '') echo '<p role="alert">'.$t('build_missing').'</p>';
            if ($row['state'] === 'queued' && (int)$row['actor'] === (int)$mybb->user['uid'] && StudioV1::allowed('edit')) {
                echo '<button name="studio_action" value="build.cancel">'.$t('build_cancel').'</button>';
            }
            if (in_array($row['state'],['failed','cancelled'],true)
                && (int)$row['actor'] === (int)$mybb->user['uid'] && StudioV1::allowed('edit')) {
                echo '<button name="studio_action" value="build.retry">'.$t('build_retry').'</button>';
            }
            if ($row['state'] === 'done' && $hash !== '') {
                echo '<details><summary>'.$t('catalog_technical').'</summary><code>'.UI::e($hash).'</code></details>';
                if ($preview) echo '<p>'.$t('build_private').'</p>';
                if ($requested === $id && StudioV1::allowed('preview')) {
                    require_once dirname(__DIR__).'/Build/ArtifactVerifier.php';
                    try {
                        $storage = \ATF\Infrastructure\Storage::configured();
                        $verified = (new \ATF\Build\ArtifactVerifier($storage))->verify($row);
                        echo '<p>'.$t('build_verified').' · '.strlen($verified['css']).' '.$t('build_size').'</p>';
                        $manifest = json_decode($verified['manifest'], true, 64, JSON_THROW_ON_ERROR);
                        foreach ($manifest['resources'] ?? [] as $revision=>$resource) {
                            if (empty($resource['appearance']['layout'])) continue;
                            echo '<details><summary>'.$t('build_header').(int)$revision.' · '.$t('build_layout').'</summary>';
                            foreach ($resource['appearance']['layout'] as $size=>$zones) {
                                foreach ($zones as $zone=>$blocks) {
                                    echo '<p>'.UI::e($size.' · '.strtoupper($zone)).'</p><ul>';
                                    foreach ($blocks as $block=>$style) {
                                        echo '<li>'.UI::e($block.' · '.$style['style'].' · '.$t('build_width').' '.$style['width']).'</li>';
                                    }
                                    echo '</ul>';
                                }
                            }
                            echo '</details>';
                        }
                        if (StudioV1::allowed('preview')) {
                            require_once dirname(__DIR__).'/Frames/Renderer.php';
                            require_once dirname(__DIR__).'/Components/VisualContract.php';
                            $definitions = $manifest['definitions'] ?? [];
                            if (isset($definitions['systemFiles'])) {
                                require_once dirname(__DIR__).'/Families/SystemProfile.php';
                                \ATF\Families\SystemProfile::verify($definitions['systemFiles']);
                            }
                            $frames = $definitions['frames'] ?? [];
                            $entry = $frames['card'] ?? reset($frames);
                            $role = $entry['base']['role'] ?? 'card';
                            $component = \ATF\Components\VisualContract::preview('atf.studio.card','default','default','default');
                            $familyCss = '';
                            if (!empty($entry['base'])) {
                                $visualFamily = $entry['base']['family'];
                                $sprite = \ATF\Frames\Geometry::sprite($visualFamily)['markup'];
                                if (!hash_equals($entry['spriteDigest'], hash('sha256', $sprite))) {
                                    throw new \DomainException('atf.frame_sprite_changed');
                                }
                                $material = $definitions['recipes'][$role] ?? [];
                                $textureMedia = $manifest['resources'][$material['texture']['resourceRevisionId'] ?? 0]['media'] ?? [];
                                $texture = $textureMedia ? \ATF\Frames\Renderer::texture($textureMedia,$storage) : '';
                                $library = $entry['library'] ?? [];
                                $media = [];
                                foreach (array_keys($library) as $revision) $media[$revision] = $manifest['resources'][$revision]['media'];
                                if ($library) $library = \ATF\Frames\Renderer::artwork($library,$media,$storage);
                                $body = \ATF\Frames\Renderer::compose($entry['base'],$component,$material,false,$texture,$library);
                            } else {
                                $candidate = $definitions['legacyVisualFamily'] ?? $row['slug'];
                                $visualFamily = isset(af_atf_previewable_visual_families()[$candidate])
                                    ? $candidate : af_atf_default_visual_family();
                                $sprite = \ATF\Frames\Geometry::sprite($visualFamily)['markup'];
                                $familyCss = \ATF\Frames\Renderer::presetCss($visualFamily);
                                $body = \ATF\Frames\Renderer::preset('card', $visualFamily, $component);
                            }
                            $commonCss = file_get_contents(dirname(__DIR__, 2).'/assets/studio-visual.css');
                            $css = $verified['css'];
                            $attrs = '';
                            foreach (['palette','background','header'] as $key) {
                                if (is_int($manifest['defaults'][$key] ?? null)) {
                                    $attrs .= ' data-atf-'.$key.'="'.$manifest['defaults'][$key].'"';
                                }
                            }
                            $background = $manifest['resources'][$manifest['defaults']['background'] ?? 0] ?? [];
                            if (!empty($background['blob'])) {
                                require_once dirname(__DIR__).'/Assets/Media.php';
                                $media = $background['media'];
                                [$metadata,$bytes] = \ATF\Assets\Media::verifiedDerivative($storage, [
                                    'mime'=>$media['mime'],'original_hash'=>$media['source'],
                                    'derivative'=>json_encode($media, JSON_THROW_ON_ERROR),
                                ]);
                                $extension = match ($metadata['mime']) {
                                    'image/png'=>'png', 'image/webp'=>'webp', default=>throw new \DomainException('atf.background_type'),
                                };
                                $file = $metadata['sha256'].'.'.$extension;
                                if (($definitions['delivery'] ?? null) === 'mybb') {
                                    require_once dirname(__DIR__).'/Runtime/PublicAssets.php';
                                    $file = \ATF\Runtime\PublicAssets::reference($file);
                                }
                                $css = str_replace('url("'.$file.'")',
                                    'url("data:'.$metadata['mime'].';base64,'.base64_encode($bytes).'")', $css);
                            }
                            if (!empty($definitions['publicFonts'])) {
                                require_once dirname(__DIR__).'/Assets/EditorFonts.php';
                                require_once dirname(__DIR__).'/Runtime/PublicAssets.php';
                                foreach ($definitions['publicFonts'] as $face) {
                                    $file = \ATF\Assets\EditorFonts::filename($face);
                                    $reference = ($definitions['delivery'] ?? null) === 'mybb'
                                        ? \ATF\Runtime\PublicAssets::reference($file) : $file;
                                    $bytes = $storage->readPrivate($face['sha256'],$face['bytes']);
                                    $css = str_replace('url("'.$reference.'")',
                                        'url("data:font/'.$face['format'].';base64,'.base64_encode($bytes).'")', $css);
                                }
                            } elseif (!empty($definitions['fonts'])) {
                                require_once dirname(__DIR__).'/Assets/EditorFonts.php';
                                $fontCss = \ATF\Assets\EditorFonts::previewCss(json_decode(json_encode($definitions['fonts'],
                                    JSON_THROW_ON_ERROR), false, 32, JSON_THROW_ON_ERROR), ['body','heading']);
                                $css .= $fontCss['css'];
                                if ($fontCss['missing']) echo '<p>'.$t('build_font_fallback').'</p>';
                            }
                            if (stripos($commonCss.$familyCss.$css, '</style') !== false) {
                                throw new \DomainException('atf.preview_css');
                            }
                            $document = '<!doctype html><html data-atf-build-family="'.UI::e($row['slug']).'"'.$attrs
                                .' data-atf-visual-family="'.UI::e($visualFamily).'"><head>'
                                .'<meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; img-src data:; font-src data:; style-src &apos;unsafe-inline&apos;">'
                                .'<style>'.$commonCss.$familyCss.$css
                                .'body{margin:0;color:var(--atf-color-text);background-color:var(--atf-color-surface);'
                                .'background-image:var(--atf-style-background-image,none);background-position:var(--atf-bg-position,center);'
                                .'background-size:var(--atf-bg-size,cover);background-repeat:var(--atf-bg-repeat,no-repeat)}'
                                .'</style></head><body class="atf-active">'.$sprite.$body.'</body></html>';
                            $reviewedPreview = true;
                            echo '<iframe sandbox="" title="'.$t('build_iframe').'" srcdoc="'.htmlspecialchars($document, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"></iframe>';
                        }
                        $scriptReview = $manifest['definitions']['scriptModules'] ?? [];
                        if (StudioV1::allowed('css')) echo '<details><summary>'.$t('build_css_source')
                            .'</summary><pre>'.UI::e($verified['css']).'</pre></details>';
                    } catch (\Throwable $error) {
                        if ($error instanceof \DomainException && $error->getMessage() === 'atf.frame_sprite_changed') {
                            echo '<p role="alert">'.$t('build_sprite').'</p>';
                        } else {
                            $reason = $error instanceof \DomainException && preg_match('/^atf\.[a-z0-9_]+$/D', $error->getMessage())
                                ? $error->getMessage() : 'atf.build_preview_failed';
                            global $lang;
                            $key = str_replace('atf.', 'atf_studio_reason_', $reason);
                            echo '<p role="alert">'.$t('build_integrity').' · '.UI::e($lang->{$key} ?? $lang->atf_studio_reason_build_preview_failed ?? $reason).'</p>
                                <details><summary>'.$t('build_tech').'</summary><p>'.UI::e($reason).'</p></details>';
                            self::previous($db, $family, (int)($last['previous_operation'] ?? 0), $id);
                        }
                    }
                } elseif (StudioV1::allowed('preview')) {
                    echo UI::link(\AF_Admin_Adaptivethemeframework::url('studio', [
                        'snapshot'=>$snapshot,'result'=>$id,'studio_area'=>'manage',
                        'manage_view'=>$publication ? 'publication' : 'builds']), StudioText::raw('build_verify'));
                }
                if ($publication && !$row['reviewer']) {
                    echo '<p>'.$t($accept ? 'build_awaiting_acceptance' : 'build_awaiting_reviewer').'</p>';
                }
                if (!$preview && !$row['reviewer'] && $accept && $reviewedPreview) {
                    echo '<label><input type="checkbox" required name="confirmed" value="1"> '.$t('build_check').'</label>
                        <button name="studio_action" value="build.accept">'.$t('build_accept').'</button>';
                } elseif ($row['reviewer']) {
                    echo $t('build_reviewer').' '.(int)$row['reviewer'].' ';
                    if ($id === (int)($last['operation_id'] ?? 0)) echo $t('build_active');
                    elseif ($rollback && isset($published[$id])) {
                        echo '<button name="studio_action" value="build.rollback">'.$t('build_rollback').'</button>';
                    } elseif ($publish) echo '<button name="studio_action" value="build.publish">'.$t('build_publish').'</button>';
                }
            }
            echo '</form>';
            if ($publication && $row['reviewer'] && $scriptReview && StudioV1::allowed('security')) {
                require_once dirname(__DIR__).'/Runtime/Safety.php';
                foreach ($scriptReview as $module) {
                    $approved = \ATF\Runtime\Safety::scriptApproved($db,(int)$row['snapshot_id'],
                        $module['digest'],$row['build_hash'],$module['version']);
                    if (!$approved && !StudioV1::allowed('publish_trusted')) continue;
                    echo $form.'><input type="hidden" name="my_post_key" value="'.UI::e($mybb->post_code).'">'
                        .'<input type="hidden" name="operationId" value="'.$id.'">'
                        .'<input type="hidden" name="revisionId" value="'.(int)$row['snapshot_id'].'">'
                        .'<input type="hidden" name="buildHash" value="'.$hash.'">'
                        .'<input type="hidden" name="digest" value="'.UI::e($module['digest']).'">'
                        .'<input type="hidden" name="moduleVersion" value="'.UI::e($module['version']).'">'
                        .'<p>'.UI::e($module['id']).' · <code>'.UI::e($module['digest']).'</code></p>';
                    if (!$approved) {
                        try {
                            $source = \ATF\Infrastructure\Storage::configured()->readPrivate($module['digest'], $module['bytes']);
                            echo '<details><summary>'.$t('script_review_source').'</summary><pre>'.UI::e($source).'</pre></details>';
                        } catch (\Throwable $error) {
                            echo '<p role="alert">'.$t('expert_scripts_storage').'</p></form>';
                            continue;
                        }
                        echo '<label><input type="checkbox" required name="confirmTrusted" value="1"> '.$t('script_confirm_public').'</label>'
                            .'<label>SHA-256 <input name="confirmDigest" required pattern="[a-f0-9]{64}" maxlength="64"></label>';
                    }
                    echo '<button name="studio_action" value="script.'.($approved ? 'revoke' : 'grant').'">'
                        .$t($approved ? 'expert_revoke' : 'script_grant').'</button></form>';
                }
            }
        }
        if (!$count) echo '<p>'.$t('build_none').'</p>';
        echo '</details>';
    }

    /** Offer a verified last-good result in ACP without changing any pointer or review. */
    private static function previous(object $db, int $family, int $operation, int $failed): void
    {
        if ($operation < 1 || $operation === $failed) return;
        require_once __DIR__.'/Recovery.php';
        $p = TABLE_PREFIX.'af_atf_';
        $checked = Recovery::resolve('build', ['previous'=>static function () use ($db,$p,$family,$operation): ?array {
            $query = $db->write_query("SELECT a.*,f.portable_id,r.revision_no,o.kind FROM {$p}build_artifacts a
                JOIN {$p}operations o ON a.operation_id=o.id AND o.state='done' AND o.kind='compile_snapshot'
                    AND a.input_digest=o.input_digest AND a.snapshot_id=o.target
                JOIN {$p}build_acceptances c ON c.operation_id=a.operation_id AND c.build_hash=a.build_hash
                JOIN {$p}family_revisions r ON r.id=a.snapshot_id AND r.family_id={$family}
                JOIN {$p}families f ON f.id=r.family_id WHERE a.operation_id={$operation}", true);
            $row = $query ? $db->fetch_array($query) : null;
            if (!$row) return null;
            (new \ATF\Build\ArtifactVerifier(\ATF\Infrastructure\Storage::configured()))->verify($row);
            return $row;
        }]);
        if ($checked['value'] === null) return;
        $url = \AF_Admin_Adaptivethemeframework::url('studio', [
            'snapshot'=>(int)$checked['value']['snapshot_id'],'result'=>$operation,
        ]);
        echo '<p>'.UI::link($url, StudioText::raw('build_previous').' #'.$operation).'</p>';
    }
}
