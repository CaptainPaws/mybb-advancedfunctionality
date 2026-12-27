<?php
declare(strict_types=1);

namespace ATF\Runtime;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Safety.php';
require_once __DIR__.'/Appearance.php';
require_once __DIR__.'/Activation.php';

final class Panel
{
    public static function configured(): bool
    {
        $override = Activation::override();
        if ($override !== null) return $override;
        if (!defined('ATF_STUDIO_SCHEMA_ENABLED') || ATF_STUDIO_SCHEMA_ENABLED !== true) return false;
        global $db;
        static $enabled = null;
        return $enabled ??= isset($db) && Activation::state($db,0)['enabled'];
    }

    private static function enabled(bool $document = false): bool
    {
        return self::configured()
            && defined('ATF_STUDIO_SCHEMA_ENABLED') && ATF_STUDIO_SCHEMA_ENABLED === true
            && ($document ? Safety::mode() !== 'base' : Safety::mode() === 'normal') && !defined('IN_ADMINCP');
    }

    private static function query(string $sql): mixed
    {
        global $db;
        return $db->write_query($sql, true) ?: throw new \RuntimeException('atf.appearance_read');
    }

    private static function model(int $uid, bool $lock, bool $previous = false): array
    {
        global $db;
        static $models = [];
        $key = $uid.':'.(int)$previous;
        if (!$lock && isset($models[$key])) return $models[$key];
        $p = TABLE_PREFIX;
        $suffix = $lock ? ' FOR UPDATE' : '';
        $invalid = static function (string $operation,string $choices) use ($p): string {
            return "EXISTS (SELECT 1 FROM {$p}af_atf_resource_refs x
                LEFT JOIN {$p}af_atf_resource_revisions v ON x.resource_revision_id=v.id
                LEFT JOIN {$p}af_atf_resources r ON r.id=v.resource_id
                LEFT JOIN {$p}af_atf_asset_blobs z ON z.sha256=v.blob_hash
                WHERE x.scope='build' AND x.source_id={$operation}
                AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT({$choices},
                    CONCAT('$.matrix.',CHAR(34 USING utf8mb4),x.resource_revision_id,CHAR(34 USING utf8mb4),'.choiceOnly'))),'false')<>'true'
                AND (v.id IS NULL OR r.id IS NULL OR v.status IN ('archived','quarantined')
                    OR r.state IN ('archived','quarantined') OR (v.blob_hash IS NOT NULL AND COALESCE(z.status,'')<>'validated')))";
        };
        $operation = $previous ? "(SELECT jp.operation_id FROM {$p}af_atf_publications jp
            JOIN {$p}af_atf_appearance_index pi ON pi.operation_id=jp.operation_id
            JOIN {$p}af_atf_build_acceptances pa ON pa.operation_id=pi.operation_id AND pa.build_hash=pi.build_hash
            WHERE jp.family_id=f.id AND jp.generation<j.generation AND jp.operation_id<>j.operation_id
            AND NOT ".$invalid('jp.operation_id','pi.choices')." ORDER BY jp.generation DESC LIMIT 1)" : 'j.operation_id';
        $rows = self::query("SELECT f.slug,f.name,i.choices,i.build_hash,i.operation_id,b.snapshot_id,j.generation,b.css_digest,COALESCE(vs.version,0) AS visibility_version
            FROM {$p}af_atf_families f JOIN {$p}af_atf_publications j ON j.family_id=f.id
            AND j.generation=(SELECT MAX(generation) FROM {$p}af_atf_publications WHERE family_id=f.id)
            JOIN {$p}af_atf_appearance_index i ON i.operation_id={$operation}
            JOIN {$p}af_atf_build_acceptances a ON a.operation_id=i.operation_id AND a.build_hash=i.build_hash
            JOIN {$p}af_atf_build_artifacts b ON b.operation_id=i.operation_id AND b.build_hash=i.build_hash
            LEFT JOIN {$p}af_atf_activation vs ON vs.family_id=f.id
            WHERE COALESCE(vs.enabled,1)=1 AND f.status='active' AND f.active_revision_id=j.snapshot_id AND NOT ".$invalid('i.operation_id','i.choices')."
            ORDER BY f.id LIMIT 65{$suffix}");
        $index = $names = $versions = $saved = $ids = [];
        $allowNoBackground = !empty(af_atf_config_library('backgrounds')['library']['allow_none']);
        while ($row = $db->fetch_array($rows)) {
            $slug = $row['slug'];
            if (count($index) >= 64) throw new DomainException('atf.panel_limit');
            $index[$slug] = json_decode($row['choices'], true, 16, JSON_THROW_ON_ERROR);
            $index[$slug]['css'] = $row['css_digest'];
            $index[$slug]['scriptBuild'] = $row['build_hash'];
            $index[$slug]['scriptSnapshot'] = (int)$row['snapshot_id'];
            $index[$slug]['operation'] = (int)$row['operation_id'];
            $index[$slug]['allowNoBackground'] = $allowNoBackground;
            $ids[$index[$slug]['id']] = $slug;
            $names[$slug] = $row['name'];
            $versions[$slug] = [$row['generation'], $row['build_hash'], $row['visibility_version']];
        }
        $pairs = [];
        foreach ($index as $family) {
            $familyId = (int)$family['id'];
            foreach (array_keys($family['matrix']) as $revision) $pairs[] = '('.$familyId.','.(int)$revision.')';
        }
        $allowed = [];
        if ($pairs) {
            $active = self::query("SELECT c.family_id,c.resource_revision_id FROM {$p}af_atf_compatibility c
                JOIN {$p}af_atf_resource_revisions v ON v.id=c.resource_revision_id
                JOIN {$p}af_atf_resources r ON r.id=v.resource_id
                LEFT JOIN {$p}af_atf_asset_blobs z ON z.sha256=v.blob_hash
                WHERE (c.family_id,c.resource_revision_id) IN (".implode(',',$pairs).")
                AND c.enabled=1 AND c.technical='valid' AND c.artistic='compatible'
                AND v.status IN ('available','validated') AND r.state NOT IN ('archived','quarantined')
                AND (v.blob_hash IS NULL OR z.status='validated'){$suffix}");
            while ($row = $db->fetch_array($active)) $allowed[$row['family_id']][$row['resource_revision_id']] = true;
        }
        foreach ($index as $slug=>&$family) {
            $family['matrix'] = array_intersect_key($family['matrix'], $allowed[$family['id']] ?? []);
            uasort($family['matrix'], [\ATF\Assets\Compatibility::class,'compareChoices']);
            foreach (\ATF\Assets\Compatibility::ROLES as $role) {
                $defaultRevision = $family['defaults'][$role] ?? null;
                if ($defaultRevision !== null && isset($family['matrix'][$defaultRevision])) continue;
                if ($defaultRevision === null && (!empty($family['stockPresentation'])
                    || ($role === 'background' && !empty($family['allowNoBackground'])))) continue;
                unset($family['defaults'][$role]);
                foreach ($family['matrix'] as $revision=>$option) {
                    if ($option['role'] !== $role) continue;
                    $family['defaults'][$role] = $revision;
                    break;
                }
                if (!isset($family['defaults'][$role]) && empty($family['stockPresentation'])) {
                    unset($index[$slug],$names[$slug],$versions[$slug],$ids[$family['id']]);
                    break;
                }
            }
            if (isset($index[$slug])) $versions[$slug][] = array_keys($family['matrix']);
        }
        unset($family);
        if (!$index) throw new DomainException('atf.empty_index');
        $default = af_atf_default_visual_family();
        $configured = Activation::state($db,0)['defaultFamily'];
        if (isset($ids[$configured])) $default = $ids[$configured];
        if (!isset($index[$default])) $default = array_key_first($index);
        if ($uid > 0) {
            $rows = self::query("SELECT family_id,schema_version,edit_version,preferences FROM {$p}af_atf_user_family_preferences
                WHERE uid={$uid} ORDER BY family_id{$suffix}");
            while ($row = $db->fetch_array($rows)) {
                if ((int)$row['schema_version'] !== 1) throw new DomainException('atf.preference_schema');
                $accountVersions[(int)$row['family_id']] = $row['edit_version'];
                $slug = $ids[$row['family_id']] ?? null;
                if (!$slug) continue;
                $saved['families'][$slug] = json_decode($row['preferences'], true, 16, JSON_THROW_ON_ERROR);
                $versions[$slug][] = $row['edit_version'];
            }
            $rows = self::query("SELECT preference_key,preference_value FROM {$p}af_presentation_preferences
                WHERE uid={$uid} AND preference_key IN ('visual_family','atf_motion','atf_hide_personal') ORDER BY preference_key{$suffix}");
            while ($row = $db->fetch_array($rows)) {
                if ($row['preference_key'] === 'visual_family') $saved['selected'] = $row['preference_value'];
                elseif ($row['preference_key'] === 'atf_hide_personal') $saved['global']['hidePersonal'] = $row['preference_value'] === '1';
                else $saved['global']['motion'] = $row['preference_value'];
            }
        }
        $version = hash('sha256', json_encode([$default,$versions,$saved,$accountVersions ?? [],$allowNoBackground], JSON_THROW_ON_ERROR));
        $model = compact('index','names','saved','version','default');
        if (!$lock) $models[$key] = $model;
        return $model;
    }

    private static function guest(object $request): array
    {
        $selected = $request->cookies['atf_visual_family'] ?? '';
        $value = $request->cookies['atf_family_resources'] ?? '';
        $families = [];
        if (is_string($value) && strlen($value) < 4096) {
            $decoded = json_decode($value,true,8);
            if (is_array($decoded)) {
                foreach (array_slice($decoded,0,18,true) as $slug=>$resources) {
                    if (!is_string($slug) || !preg_match('/^[a-z0-9-]{1,80}$/D',$slug) || !is_array($resources)) continue;
                    foreach (\ATF\Assets\Compatibility::ROLES as $role) {
                        $choice = $resources[$role] ?? null;
                        if (is_string($choice) && (preg_match('/^[a-f0-9-]{36}$/D',$choice)
                            || ($role === 'background' && $choice === 'none'))) {
                            $families[$slug]['resources'][$role] = $choice;
                        }
                    }
                }
            }
        }
        return ['selected'=>$selected, 'families'=>$families,'global'=>[
            'motion'=>af_atf_viewer_policy()['motion'] ?? 'moderate',
            'hidePersonal'=>($request->cookies['atf_hide_personal'] ?? '') === '1']];
    }

    /** Return only a verified same-site file reference. No compilation or private file reads. */
    public static function document(): ?array
    {
        global $mybb;
        if (!self::enabled(true) || af_atf_visual_family_live_preview() !== null) return null;
        static $checked = false, $document = null;
        if ($checked) return $document;
        $checked = true;
        $mode = Safety::mode();
        $previous = $mode === 'previous';
        try {
            $build = self::documentFor($previous);
        } catch (\Throwable $error) {
            $build = null;
        }
        if ($build !== null) return $document = $build;
        if ($previous) {
            error_log('[ATF] previous build unavailable; using packaged presentation');
            return null;
        }
        try {
            $fallback = self::documentFor(true);
            if ($fallback !== null) error_log('[ATF] active build unavailable; using previous publication');
            return $document = $fallback;
        } catch (\Throwable $error) {
            return null;
        }
    }

    private static function documentFor(bool $previous): ?array
    {
        global $mybb;
        $uid = (int)$mybb->user['uid'];
        $model = self::model($uid, false, $previous);
        $guest = $uid ? [] : self::guest($mybb);
        $requested = ($uid ? ($model['saved']['selected'] ?? '') : $guest['selected']);
        if (is_string($requested) && $requested !== '' && !isset($model['index'][$requested])
            && isset(af_atf_ready_visual_families()[$requested])) {
            global $db;
            $legacy = $db->escape_string($requested);
            $p = TABLE_PREFIX.'af_atf_';
            $published = self::query("SELECT 1 FROM {$p}families f JOIN {$p}publications j ON j.family_id=f.id
                WHERE f.slug='{$legacy}' LIMIT 1");
            // Keep the existing appearance while another family is being migrated.
            if (!$db->fetch_array($published)) return null;
        }
        if (!$previous && is_string($requested) && $requested !== '' && !isset($model['index'][$requested])) {
            // Prefer the previously approved build of a family whose active build became invalid.
            try {
                if (isset(self::model($uid,false,true)['index'][$requested])) return null;
            } catch (\Throwable) {
                // The effective default remains eligible.
            }
        }
        $resolved = Appearance::resolve($model['index'], $model['default'], $uid ? $model['saved'] : null, $guest, false);
        $slug = $resolved['family'];
        $family = $model['index'][$slug];
        $digest = $family['css'];
        if (!preg_match('/^[a-f0-9]{64}$/D', $digest) || !preg_match('/^[a-z0-9-]+$/D', $slug)) return null;
        $url = self::assetUrl($family,$digest.'.css',true,$previous);
        if ($url === '') return null;
        $media = $family['media'][$resolved['effective']['background'] ?? 0] ?? null;
        if ($media !== null && (!is_string($media) || !preg_match('/^[a-f0-9]{64}\.(?:png|webp)$/D',$media)
            || self::assetUrl($family,$media,true) === '')) return null;
        $attrs = ' data-atf-build-family="'.$slug.'"';
        foreach ($resolved['effective'] as $role=>$revision) {
            if ($revision !== null) $attrs .= ' data-atf-'.$role.'="'.(int)$revision.'"';
            elseif ($role === 'background') $attrs .= ' data-atf-background="none"';
        }
        if (!$uid) {
            if (defined('ATF_GUEST_PREFERENCE_MIGRATION') && ATF_GUEST_PREFERENCE_MIGRATION === true) {
                $legacy = [];
                foreach ($family['matrix'] as $entry) {
                    $key = $entry['legacyKey'] ?? null;
                    $role = $entry['role'];
                    if (!in_array($role,\ATF\Assets\Compatibility::ROLES,true)) continue;
                    if (is_string($key) && isset($resolved['choices'][$role][$entry['portableId']])) {
                        $legacy[$role][$key] = $entry['portableId'];
                    }
                }
                $attrs .= ' data-atf-legacy-map="'.htmlspecialchars_uni(json_encode($legacy, JSON_THROW_ON_ERROR)).'"';
            }
            if (!isset($mybb->cookies['atf_family_resources'])) {
                $attrs .= ' data-atf-choices="'.htmlspecialchars_uni(json_encode($resolved['choices'], JSON_THROW_ON_ERROR)).'"';
            }
        }
        $animations = Safety::mode() === 'normal' && is_array($family['animations'] ?? null)
            ? array_slice($family['animations'],0,12,true) : [];
        $motion = $resolved['motion'];
        $link = '<link rel="stylesheet" data-atf-build href="'.htmlspecialchars_uni($url).'" integrity="sha256-'
            .base64_encode(hex2bin($digest)).'">';
        $header = $family['headers'][$resolved['effective']['header'] ?? 0] ?? null;
        $profile = $family['profile'] ?? null;
        $decoration = $family['decorations'] ?? [];
        $decorationAssets = [];
        foreach ($decoration as $entry) {
            foreach (array_keys($entry['artwork']) as $id) {
                $file = $family['media'][$id] ?? '';
                if (!isset($decorationAssets[$id])) $decorationAssets[$id] = self::assetUrl($family,$file,false,$previous);
            }
        }
        $policies = Safety::mode() === 'normal' ? ($family['policies'] ?? []) : [];
        foreach (['personal','element'] as $kind) {
            if (empty($policies[$kind])) continue;
            $surfaces = &$policies[$kind];
            foreach ($surfaces as &$rule) {
                $id = $rule['ornament']['resourceRevisionId'] ?? 0;
                $rule['ornamentUrl'] = $id ? self::assetUrl($family,$family['media'][$id] ?? '',false,$previous) : '';
            }
            unset($rule);
        }
        unset($surfaces);
        $forumAssets = [];
        foreach ($policies['forum'] ?? [] as $rule) {
            foreach (['background','ornament'] as $field) {
                $revision = $rule[$field]['resourceRevisionId'] ?? 0;
                if ($revision && !isset($forumAssets[$revision])) {
                    $forumAssets[$revision] = self::assetUrl($family,$family['media'][$revision] ?? '',false,$previous);
                }
            }
        }
        $document = compact('attrs','link','header','slug','profile','animations','motion','decoration','decorationAssets','policies','forumAssets');
        if (!$previous && Safety::mode() === 'normal' && Safety::publicScriptsEnabled() && !empty($family['scriptModules'])) {
            $document['scriptBuild'] = $family['scriptBuild'];
            $document['scriptSnapshot'] = $family['scriptSnapshot'];
            $document['scriptModules'] = array_column($family['scriptModules'], null, 'version');
        }
        return $document;
    }

    private static function assetUrl(array $family, string $file, bool $check = false, bool $previous = false): string
    {
        if (!preg_match('/^([a-f0-9]{64})\.(css|png|webp|svg)$/D',$file,$match)) return '';
        if (($family['delivery'] ?? null) === 'mybb') {
            require_once __DIR__.'/PublicAssets.php';
            global $db;
            return !$check || PublicAssets::available($db,$family['operation'],$file) ? PublicAssets::url($file) : '';
        }
        if (!defined('ATF_STORAGE_VERIFIED') || ATF_STORAGE_VERIFIED !== true || !defined('ATF_STORAGE_ROOTS')) return '';
        $root = realpath(MYBB_ROOT);
        $dir = ATF_STORAGE_ROOTS['public'] ?? '';
        if (!$root || !is_string($dir) || realpath($dir) !== $dir || !str_starts_with($dir,$root.'/')
            || !is_file($dir.'/'.$file) || is_link($dir.'/'.$file)) return '';
        if ($previous && !hash_equals($match[1],hash_file('sha256',$dir.'/'.$file) ?: '')) return '';
        return af_asset_build_url(substr($dir,strlen($root)).'/'.$file);
    }

    public static function forumAsset(int $revision): string
    {
        return self::document()['forumAssets'][$revision] ?? '';
    }

    public static function frameDecoration(string $role): string
    {
        $document = self::document();
        $entry = $document['decoration'][$role] ?? null;
        if (!$entry) return '';
        $library = [];
        foreach ($entry['artwork'] as $id=>$settings) {
            $url = $document['decorationAssets'][$id] ?? '';
            if ($url !== '') $library[$id] = ['data'=>$url,'decoration'=>$settings];
        }
        require_once dirname(__DIR__).'/Frames/Renderer.php';
        if (isset($entry['adaptive'])) {
            if (count($library) !== count($entry['artwork'])) return '';
            if (Safety::mode() !== 'normal') unset($entry['recipe']['motion']);
            return \ATF\Frames\Renderer::publishedFrame($entry,$library,$document['profile'] ?? null);
        }
        if (!$library) return '';
        return \ATF\Frames\Renderer::publishedDecoration($entry['plan'],$library);
    }

    public static function headerAppearance(string $revision): ?array
    {
        $document = self::document();
        $selected = $document['header'] ?? null;
        if (!is_array($selected) || ($selected['version'] ?? null) !== 1
            || !is_string($selected['revision'] ?? null) || !hash_equals($selected['revision'], $revision)) return null;
        return $selected + ['family'=>$document['slug']];
    }

    /** Render only authorized packaged ornaments and visual layout metadata. No preferences are written. */
    public static function previewStructure(object $request): array
    {
        if (!self::enabled() || $request->request_method !== 'post'
            || !verify_post_check($request->get_input('my_post_key'), true)) return [];
        $slug = $request->get_input('family');
        $model = self::model((int)$request->user['uid'], false);
        $family = $model['index'][$slug] ?? null;
        if (!$family) return [];
        $profile = af_atf_resolve_visual_family($family['profile'] ?? (isset(af_atf_ready_visual_families()[$slug]) ? $slug : null));
        $roles = $request->get_input('roles', \MyBB::INPUT_ARRAY);
        if (count($roles) > 64) return [];
        $frames = [];
        foreach ($roles as $role) {
            if (is_string($role) && preg_match('/^[a-z][a-z-]{0,47}$/D', $role)) {
                $frames[$role] = af_atf_component_frame($role, $profile['id']);
            }
        }
        $layouts = [];
        $uuid = $request->get_input('header');
        $revision = $family['defaults']['header'] ?? 0;
        foreach ($family['matrix'] as $id=>$entry) {
            if ($entry['role'] === 'header' && $entry['portableId'] === $uuid && $entry['selectable']
                && $entry['technical'] && $entry['artistic'] === 'compatible') $revision = $id;
        }
        $header = $family['headers'][$revision] ?? [];
        if (isset($header['revision']) && $header['revision'] === $request->get_input('afnRevision')
            && af_is_addon_enabled('fastnews')) {
            require_once dirname(__DIR__, 2).'/header-grid.php';
            foreach (['desktop','tablet','mobile'] as $mode) {
                $layout = $header['layout'][$mode] ?? [];
                if (!$layout) continue;
                $layouts[$mode] = [
                    'hero'=>array_map(static fn($band) => array_map('af_atf_header_grid_attributes', $band),
                        af_atf_header_grid_bands($layout['hero'] ?? [])),
                    'panel'=>array_map('af_atf_header_grid_attributes', af_atf_header_grid_flow($layout['panel'] ?? [])),
                    'below'=>array_map('af_atf_header_grid_attributes', af_atf_header_grid_flow($layout['below'] ?? [])),
                ];
            }
        }
        return ['frames'=>(object)$frames,'sprite'=>af_adaptivethemeframework_frame_library($profile['id']),
            'family'=>$profile['id'],'layouts'=>$layouts,'design'=>$layouts ? ($header['design'] ?? []) : []];
    }

    public static function preferences(): array
    {
        global $mybb, $lang;
        if (!self::enabled()) return [];
        try {
            af_load_addon_lang('adaptivethemeframework', false);
            $uid = (int)$mybb->user['uid'];
            $model = self::model($uid, false);
            $model['choices'] = $model['preview'] = [];
            foreach ($model['index'] as $slug=>$family) {
                $digest = $family['css'];
                $css = self::assetUrl($family,$digest.'.css',true);
                if ($css === '') continue;
                $model['preview'][$slug] = ['css'=>$css,
                    'integrity'=>'sha256-'.base64_encode(hex2bin($digest)), 'defaults'=>$family['defaults'],
                    'resources'=>[], 'thumbnail'=>''];
                if ($family['allowNoBackground']) {
                    $model['choices'][$slug]['background']['none'] = $lang->atf_panel_no_background;
                }
                if (isset(af_atf_visual_family_registry()[$slug])) {
                    $model['preview'][$slug]['thumbnail'] = af_asset_build_url('/inc/plugins/advancedfunctionality/addons/'
                        .'adaptivethemeframework/assets/family-thumbnails/'.$slug.'.svg');
                }
                foreach ($family['matrix'] as $revision=>$entry) {
                    if (empty($entry['selectable']) || empty($entry['technical']) || $entry['artistic'] !== 'compatible') continue;
                    $role = $entry['role'];
                    $uuid = $entry['portableId'];
                    $model['choices'][$slug][$role][$uuid] = $entry['name'] ?? $entry['slug'];
                    $media = $family['media'][$revision] ?? '';
                    $image = is_string($media) && preg_match('/^[a-f0-9]{64}\.(?:png|webp)$/D',$media)
                        ? self::assetUrl($family,$media) : '';
                    $model['preview'][$slug]['resources'][$role][$uuid] = ['id'=>(int)$revision,'image'=>$image];
                }
            }
            $model['names'] = array_intersect_key($model['names'], $model['preview']);
            if (!$model['names']) return [];
            if (!isset($model['names'][$model['default']])) $model['default'] = array_key_first($model['names']);
            $model['index'] = array_intersect_key($model['index'],$model['names']);
            foreach ($model['saved']['families'] ?? [] as $slug=>$settings) {
                $model['saved']['families'][$slug] = ['resources'=>$settings['resources'] ?? []];
            }
            if (!$uid) $model['saved'] = self::guest($mybb);
            $model['effective'] = Appearance::resolve($model['index'], $model['default'], $model['saved'], [], false);
            unset($model['effective']['saved'], $model['index']);
            return $model;
        } catch (\Throwable $error) {
            return [];
        }
    }

    public static function render(): string
    {
        global $mybb, $lang;
        $model = self::preferences();
        if (!$model) return '';
        $label = static fn(string $key): string => htmlspecialchars_uni((string)($lang->{'atf_panel_'.$key} ?? $key));
        foreach (['default','unavailable','reset_notice','save_error','selected'] as $key) {
            $model['labels'][$key] = (string)($lang->{'atf_panel_'.$key} ?? $key);
        }
        $json = htmlspecialchars_uni(json_encode($model, JSON_THROW_ON_ERROR));
        $html = '<form class="af-am-style-editor" data-atf-appearance="'.$json.'" method="post" action="'
            .htmlspecialchars_uni(af_atf_style_url('misc.php?action=atf_presentation_preference')).'">'
            .'<input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'">'
            .'<input type="hidden" name="preference_key" value="appearance"><fieldset><legend>'.$label('title').'</legend>';
        foreach (['family','palette','background','header'] as $role) {
            $html .= '<label>'.$label($role).' <select name="'.$role.'"></select></label>';
            if ($role === 'family') $html .= '<p data-atf-current-family></p><img width="120" alt="" data-atf-family-preview hidden>';
        }
        $html .= '<img width="120" alt="" data-atf-resource-preview hidden>'
            .'<label><input type="checkbox" name="hidePersonal" value="1"> '.$label('hide_personal').'</label>'
            .'<label>'.$label('motion').' <select name="motion">';
        foreach (['full','moderate','minimal'] as $motion) {
            $html .= '<option value="'.$motion.'">'.$label($motion).'</option>';
        }
        return $html.'</select></label><button type="submit">'.$label('apply').'</button>'
            .'<button type="reset">'.$label('cancel').'</button><button type="button" data-clear="current">'.$label('reset').'</button>'
            .'<button type="button" data-clear="all">'.$label('reset_all').'</button><p role="status" aria-live="polite"></p></fieldset></form>';
    }

    public static function save(object $request, int $uid): array
    {
        global $db;
        if (!self::enabled()) return [403, ['saved'=>false]];
        $p = TABLE_PREFIX;
        try {
            self::query('START TRANSACTION');
            $model = self::model($uid, true);
            $slug = $request->get_input('family');
            $motion = $request->get_input('motion');
            $family = $model['index'][$slug] ?? null;
            if (!$family || !hash_equals($model['version'], $request->get_input('version'))
                || !in_array($motion, ['full','moderate','minimal'], true)) throw new DomainException();
            $id = (int)$family['id'];
            $resources = [];
            if (!$uid) $model['saved'] = self::guest($request);
            foreach (['palette','background','header'] as $role) {
                $uuid = $request->get_input($role);
                if ($uuid === '' && $request->get_input('keep_'.$role) === '1'
                    && $request->get_input('resetAll') !== '1') {
                    $uuid = $model['saved']['families'][$slug]['resources'][$role] ?? '';
                }
                if ($uuid !== '') $resources[$role] = $uuid;
            }
            $choice = ['selected'=>$slug, 'families'=>[$slug=>['resources'=>$resources]]];
            $result = Appearance::resolve($model['index'], $model['default'], $choice, [], false);
            foreach ($result['fallbacks'] as $role=>$reason) {
                $previous = $model['saved']['families'][$slug]['resources'][$role] ?? null;
                if ($request->get_input('resetAll') === '1' || $previous !== ($resources[$role] ?? null)) {
                    throw new DomainException();
                }
            }
            if (!$uid) {
                $families = [];
                if ($request->get_input('resetAll') !== '1') {
                    foreach ($model['saved']['families'] as $key=>$values) $families[$key] = $values['resources'];
                }
                unset($families[$slug]);
                if ($resources) $families = [$slug=>$resources]+$families;
                $cookie = json_encode(array_slice($families,0,18,true),JSON_THROW_ON_ERROR);
                self::query('COMMIT');
                my_setcookie('atf_family_resources',$cookie,null,true,'Lax');
                my_setcookie('atf_visual_family',$slug,null,false,'Lax');
                my_setcookie('atf_motion',$motion,null,false,'Lax');
                my_setcookie('atf_hide_personal',$request->get_input('hidePersonal') === '1' ? '1' : '0',null,false,'Lax');
                return [200, ['saved'=>true]];
            }
            if ($request->get_input('resetAll') === '1') {
                self::query("UPDATE {$p}af_atf_user_family_preferences SET preferences=JSON_REMOVE(preferences,'$.resources','$.effects','$.darkening','$.pendingLegacyResources'),
                    edit_version=edit_version+1 WHERE uid={$uid}");
            }
            if ($family['matrix'] || $family['allowNoBackground'] || $request->get_input('resetCurrent') === '1') {
                $json = $db->escape_string(json_encode(['resources'=>$resources], JSON_THROW_ON_ERROR));
                $pending = 'preferences';
                foreach (array_keys($resources) as $role) $pending = "JSON_REMOVE({$pending},'$.pendingLegacyResources.{$role}')";
                if ($request->get_input('resetCurrent') === '1') $pending = "JSON_REMOVE({$pending},'$.pendingLegacyResources')";
                self::query("INSERT INTO {$p}af_atf_user_family_preferences
                    (uid,family_id,schema_version,edit_version,preferences) VALUES ({$uid},{$id},1,1,'{$json}')
                    ON DUPLICATE KEY UPDATE preferences=JSON_SET({$pending},
                        '$.resources',JSON_EXTRACT('{$json}','$.resources')),
                    edit_version=edit_version+1");
            }
            foreach (['visual_family'=>$slug,'atf_motion'=>$motion,
                'atf_hide_personal'=>$request->get_input('hidePersonal') === '1' ? '1' : '0'] as $key=>$value) {
                $value = $db->escape_string($value);
                self::query("INSERT INTO {$p}af_presentation_preferences (uid,preference_key,preference_value,updated_at)
                    VALUES ({$uid},'{$key}','{$value}',UNIX_TIMESTAMP())
                    ON DUPLICATE KEY UPDATE preference_value='{$value}',updated_at=UNIX_TIMESTAMP()");
            }
            self::query('COMMIT');
            require_once __DIR__.'/Events.php';
            Events::notify('preferences.changed', ['uid'=>$uid,'preference'=>'appearance']);
            return [200, ['saved'=>true]];
        } catch (\Throwable $error) {
            $db->write_query('ROLLBACK', true);
            return [$error instanceof DomainException ? 409 : 503, ['error'=>'Обновите параметры оформления']];
        }
    }
}
