<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_Adaptivethemeframework as Admin;
use AF_Admin_UI as UI;
use ATF\Assets\ManagedFiles;
use ATF\Infrastructure\QueueReadiness;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Assets/ManagedFiles.php';
require_once dirname(__DIR__).'/Infrastructure/QueueReadiness.php';
require_once __DIR__.'/StudioText.php';

final class FileManager
{
    public static function handle(object $db, object $request): array
    {
        $files = new ManagedFiles($db);
        $action = $request->get_input('studio_action');
        $folder = max(0,$request->get_input('fileFolder',\MyBB::INPUT_INT));
        $id = $request->get_input('fileEntry',\MyBB::INPUT_INT);
        $actor = (int)$request->user['uid'];
        return $files->locked(function () use ($files,$action,$folder,$id,$actor,$request): array {
            $files->folder($folder);
            if ($action === 'files.folder') {
                $files->createFolder($folder,$request->get_input('fileName'),$actor);
            } elseif ($action === 'files.upload') {
                $input = $_FILES['fileUploads'] ?? [];
                $names = $input['name'] ?? null;
                if (!is_array($names) || !$names || count($names) > ($id ? 1 : 12)) {
                    throw new DomainException('atf.files_upload');
                }
                $reports = [];
                foreach ($names as $index=>$name) {
                    if (!is_string($name)) throw new DomainException('atf.files_upload');
                    $upload = ['name'=>$name];
                    foreach (['tmp_name','size','error'] as $field) {
                        $upload[$field] = $input[$field][$index] ?? null;
                        if (!is_scalar($upload[$field])) throw new DomainException('atf.files_upload');
                    }
                    try {
                        $files->queue($folder,$upload,$actor,$id);
                        $reports[] = [substr($name,0,160),'files_pending'];
                    } catch (DomainException $error) {
                        $reports[] = [substr($name,0,160),self::errorLabel($error)];
                    }
                }
                return ['fileFolder'=>$folder,'fileReports'=>$reports];
            } elseif ($action === 'files.clean') {
                if ($request->get_input('fileConfirm') !== '1') throw new DomainException('atf.files_confirm');
                $count = $files->reconcile($folder,true)['removed'];
                return ['fileFolder'=>$folder,'fileReports'=>[[(string)$count,'files_removed']]];
            } elseif ($action === 'files.bulk') {
                $selection = $request->get_input('fileIds',\MyBB::INPUT_ARRAY);
                $operation = $request->get_input('fileOperation');
                if (!$selection || count($selection) > 50 || !in_array($operation,['move','copy','delete'],true)) {
                    throw new DomainException('atf.files_selection');
                }
                if ($operation === 'delete' && (!StudioV1::allowed('delete') || $request->get_input('fileConfirm') !== '1')) {
                    throw new DomainException('atf.files_confirm');
                }
                $target = $request->get_input('fileTarget',\MyBB::INPUT_INT);
                $reports = [];
                foreach (array_unique(array_filter($selection,'is_scalar')) as $candidate) {
                    $entry = $files->entry((int)$candidate);
                    if (!$entry || (int)$entry['parent_id'] !== $folder) continue;
                    try {
                        match ($operation) {
                            'delete'=>$files->delete($entry),
                            default=>$files->transfer($entry,$target,$actor,$operation === 'copy'),
                        };
                        $reports[] = [$entry['name'],'files_done'];
                    } catch (DomainException $error) {
                        $reports[] = [$entry['name'],self::errorLabel($error)];
                    }
                }
                return ['fileFolder'=>$folder,'fileReports'=>$reports];
            } else {
                $entry = $files->entry($id);
                if (!$entry || (int)$entry['parent_id'] !== $folder) throw new DomainException('atf.files_selection');
                match ($action) {
                    'files.rename'=>$files->rename($entry,$request->get_input('fileName')),
                    'files.admit'=>$files->admit($entry,$actor,$request->get_input('fileAuthor'),$request->get_input('fileLicense')),
                    'files.cancel'=>$files->cancel($entry,$actor),
                    'files.recover'=>$files->recover($entry),
                    default=>throw new DomainException('atf.files_selection'),
                };
            }
            return ['fileFolder'=>$folder];
        });
    }

    public static function errorLabel(DomainException $error): string
    {
        global $lang;
        $reason = $error->getMessage();
        if (preg_match('/^atf\.(queue_[a-z_]+)$/D',$reason,$match) && isset($lang->{'atf_studio_reason_'.$match[1]})) {
            return 'reason_'.$match[1];
        }
        return match ($reason) {
            'atf.files_busy','atf.files_database','atf.files_storage'=>'files_storage',
            'atf.files_used'=>'files_used', 'atf.files_name'=>'files_name',
            'atf.files_pending'=>'files_pending', 'atf.files_exists'=>'files_exists',
            'atf.files_root_missing'=>'reason_files_root_missing', 'atf.files_root_unavailable'=>'reason_files_root_unavailable',
            'atf.files_read_only'=>'reason_files_read_only', 'atf.files_unsafe_root'=>'reason_files_unsafe_root',
            'atf.files_space'=>'reason_files_space', 'atf.files_integrity'=>'reason_files_integrity',
            'atf.files_missing','atf.files_new'=>'files_missing',
            'atf.storage_file'=>'files_derivative_missing', 'atf.storage_digest'=>'reason_files_integrity',
            default=>'files_failed',
        };
    }

    private static function tree(array $folders, int $parent, int $current, array $params, int $depth = 0): string
    {
        if (!isset($folders[$parent]) || $depth === 12) return '';
        $html = '<ul>';
        foreach ($folders[$parent] as $item) {
            $id = (int)$item['id'];
            $html .= '<li>'.($id === $current ? '<strong>'.UI::e($item['name']).'</strong>'
                : UI::link(Admin::url('studio',$params+['fileFolder'=>$id]),$item['name']))
                .self::tree($folders,$id,$current,$params,$depth+1).'</li>';
        }
        return $html.'</ul>';
    }

    private static function options(array $folders, int $parent = 0, int $depth = 0): string
    {
        if ($depth === 12) return '';
        $html = '';
        foreach ($folders[$parent] ?? [] as $item) {
            $html .= '<option value="'.(int)$item['id'].'">'.UI::e(str_repeat('↳ ',$depth).$item['name']).'</option>'
                .self::options($folders,(int)$item['id'],$depth+1);
        }
        return $html;
    }

    public static function render(object $db, object $request, array $context): void
    {
        $t = [StudioText::class,'label'];
        $params = ['studio_area'=>'library','library_view'=>'files'];
        if (!empty($context['snapshot'])) $params['snapshot'] = $context['snapshot'];
        $folder = max(0,$request->get_input('fileFolder',\MyBB::INPUT_INT));
        $actor = (int)$request->user['uid'];
        $selected = $request->get_input('fileEntry',\MyBB::INPUT_INT);
        $sort = $request->get_input('fileSort');
        $search = $request->get_input('fileSearch');
        $page = max(1,min(10000,$request->get_input('filePage',\MyBB::INPUT_INT)));
        echo '<h2>'.$t('files_title').'</h2><p>'.$t('files_help').'</p>';
        try {
            $files = new ManagedFiles($db);
            $physicalFolder = $files->folder($folder);
            $folders = $files->folders();
            $entries = $files->listing($folder,$search,$sort,$page);
        } catch (DomainException $error) {
            echo '<p role="alert">'.$t(self::errorLabel($error)).'</p>';
            return;
        }
        $here = $params+['fileFolder'=>$folder];
        $form = '<form method="post" class="af-acp-panel" action="'.UI::e(Admin::url('studio_v1',$here)).'"';
        $token = '<input type="hidden" name="my_post_key" value="'.UI::e($request->post_code).'">';
        $buttons = static fn(string $action, string $label): string =>
            '<button type="submit" name="studio_action" value="'.$action.'">'.$t($label).'</button>';
        $canDelete = StudioV1::allowed('delete');
        $canUpload = StudioV1::mediaEnabled();
        $queueIssues = $canUpload ? QueueReadiness::inspect($db)['issues'] : [];
        $canUpload = $canUpload && !$queueIssues;
        $confirm = '<label><input type="checkbox" name="fileConfirm" value="1"> '.$t('files_confirm').'</label>';
        echo '<nav aria-label="'.$t('files_tree').'">'.UI::link(Admin::url('studio',$params),StudioText::raw('files_root'))
            .self::tree($folders,0,$folder,$params).'</nav>';
        echo $form.'>'.$token.'<label>'.$t('files_name_field').' <input name="fileName" maxlength="120" required></label> '
            .$buttons('files.folder','files_new_folder').'</form>';
        if ($canUpload) {
            echo $form.' enctype="multipart/form-data">'.$token.'<label>'.$t('files_upload_field')
                .' <input type="file" name="fileUploads[]" multiple required accept="image/png,image/jpeg,image/webp,image/avif,image/svg+xml"></label> '
                .$buttons('files.upload','files_queue').'</form>';
        } else {
            echo '<p>'.$t($queueIssues ? self::errorLabel(new DomainException(reset($queueIssues))) : 'asset_upload_blocked').'</p>';
        }
        echo '<form method="get">';
        parse_str((string)parse_url(html_entity_decode(Admin::url('studio',$here)), PHP_URL_QUERY), $query);
        foreach ($query as $key=>$value) {
            if (is_scalar($value)) echo '<input type="hidden" name="'.UI::e($key).'" value="'.UI::e($value).'">';
        }
        echo '<label>'.$t('files_search').' <input name="fileSearch" value="'.UI::e($search).'"></label> '
            .'<label>'.$t('files_sort').' <select name="fileSort">';
        foreach (['name','size','type','recent'] as $option) {
            echo '<option value="'.$option.'"'.($sort === $option ? ' selected' : '').'>'.$t('files_sort_'.$option).'</option>';
        }
        echo '</select></label> <button>'.$t('files_filter').'</button></form>';
        if (!$entries) {
            echo '<p data-atf-empty role="status">'.$t($search === '' ? 'files_empty_folder' : 'files_empty_search').'</p>';
        }
        if ($entries) {
            echo $form.'>'.$token.'<div class="atf-studio-table-scroll" role="region" tabindex="0" aria-label="'
                .$t('files_title').'"><table class="tborder"><thead><tr><th>'.$t('files_select').'</th><th>'.$t('files_name_field')
            .'</th><th>'.$t('files_size').'</th><th>'.$t('files_type').'</th><th>'.$t('files_status').'</th></tr></thead><tbody>';
            foreach (array_slice($entries,0,50) as $entry) {
                $id = (int)$entry['id'];
                $isFolder = $entry['kind'] === 'folder';
                $link = $isFolder ? $params+['fileFolder'=>$id] : $here+['fileEntry'=>$id];
                $state = 'files_ready';
                if ((int)$entry['media_id']) {
                    $state = ($entry['operation_state'] ?? '') === 'failed' ? 'files_failed' :
                        (($entry['media_state'] ?? '') === 'review' ? 'files_review' : 'files_pending');
                } elseif (!$isFolder && !$files->present($entry,$physicalFolder)) {
                    $state = 'files_missing';
                }
                echo '<tr><td><input type="checkbox" name="fileIds[]" value="'.$id.'" aria-label="'
                    .UI::e($entry['name']).'"></td><td>'.UI::link(Admin::url('studio',$link),$entry['name']).' ';
                if ($isFolder) echo UI::link(Admin::url('studio',$here+['fileEntry'=>$id]), StudioText::raw('files_rename'));
                echo '</td><td>'.UI::e((string)($entry['bytes'] ?? '—')).'</td><td>'
                    .($isFolder ? $t('files_folder') : UI::e($entry['mime'] ?? '—')).'</td><td>'.$t($state).'</td></tr>';
            }
            echo '</tbody></table></div><label>'.$t('files_bulk').' <select name="fileOperation"><option value="move">'.$t('files_move')
                .'</option><option value="copy">'.$t('files_copy').'</option>'
                .($canDelete ? '<option value="delete">'.$t('files_delete').'</option>' : '').'</select></label> '
                .'<label>'.$t('files_target').' <select name="fileTarget"><option value="0">'.$t('files_root').'</option>'
                .self::options($folders).'</select></label> '.($canDelete ? $confirm : '').' '.$buttons('files.bulk','files_apply').'</form>';
        }
        $paging = $here+['fileSearch'=>$search,'fileSort'=>$sort];
        if ($page > 1) echo UI::link(Admin::url('studio',$paging+['filePage'=>$page-1]), StudioText::raw('files_prev'));
        if (count($entries)>50) echo UI::link(Admin::url('studio',$paging+['filePage'=>$page+1]), StudioText::raw('files_next'));
        if ($selected) {
            $entry = $files->entry($selected);
            if ($entry && (int)$entry['parent_id'] === $folder) {
                self::details($files,$entry,$form,$token,$buttons,$canUpload,$actor,$params);
            }
        }
        try {
            $scan = $files->reconcile($folder,false);
            if ($scan['unknown']) {
                echo '<details><summary>'.$t('files_unknown').'</summary><ul>';
                foreach ($scan['unknown'] as $name) echo '<li>'.UI::e($name).'</li>';
                echo '</ul></details>';
                if ($canDelete) echo $form.'>'.$token.$confirm.' '.$buttons('files.clean','files_clean').'</form>';
            }
        } catch (DomainException $error) {
            if ($error->getMessage() !== 'atf.files_new') {
                echo '<p>'.$t(self::errorLabel($error)).'</p>';
                if (StudioV1::allowed('security')) echo '<p>'.UI::link(Admin::url('studio',[
                    'studio_area'=>'manage','manage_view'=>'readiness',
                ]),StudioText::raw('diag_readiness_title')).'</p>';
            }
        }
    }

    private static function details(ManagedFiles $files, array $entry, string $form, string $token,
        callable $buttons, bool $canUpload, int $actor, array $params): void
    {
        $t = [StudioText::class,'label'];
        $id = (int)$entry['id'];
        $token .= '<input type="hidden" name="fileEntry" value="'.$id.'">';
        echo '<h4>'.UI::e($entry['name']).'</h4>'.$form.'>'.$token.'<label>'.$t('files_name_field')
            .' <input name="fileName" maxlength="120" value="'.UI::e($entry['name']).'" required></label> '
            .$buttons('files.rename','files_rename').'</form>';
        if ($entry['kind'] === 'folder') return;
        $resource = (int)$entry['resource_id'];
        if ($resource) {
            try {
                $facts = $files->info($entry);
                $physicalIssue = null;
                AssetManager::mediaPreview($facts,$files->preview($entry,$facts,$physicalIssue));
                if ($physicalIssue !== null) echo '<p role="status">'.$t(self::errorLabel($physicalIssue)).'</p>';
                if (!$files->hasOriginal($facts)) echo '<p role="status">'.$t('files_original_missing').'</p>';
                echo '<p>'.$t($files->used($resource) ? 'files_used' : 'files_unused').'</p>'
                    .UI::link(Admin::url('studio',['studio_area'=>'library','resource'=>$resource]+array_intersect_key($params,['snapshot'=>true])),StudioText::raw('files_catalog'));
                echo $form.'>'.$token.$buttons('files.recover','files_recover').'</form>';
            } catch (DomainException $error) {
                echo '<p role="alert">'.$t(self::errorLabel($error)).'</p>';
            }
        }
        if ((int)$entry['media_id'] > 0 && (int)$entry['actor'] === $actor) {
            echo '<p>'.UI::link(Admin::url('studio_media',['mediaId'=>(int)$entry['media_id']]),StudioText::raw('files_review')).'</p>';
            echo $form.'>'.$token;
            if (!$resource) {
                echo '<label>'.$t('files_author').' <input name="fileAuthor" maxlength="120" required></label> '
                    .'<label>'.$t('files_license').' <input name="fileLicense" maxlength="120" required></label> ';
            }
            echo $buttons('files.admit','files_admit').'</form>'.$form.'>'.$token
                .$buttons('files.cancel','files_cancel').'</form>';
        } elseif ($resource && !(int)$entry['media_id'] && $canUpload) {
            echo $form.' enctype="multipart/form-data">'.$token.'<label>'.$t('files_replace')
                .' <input type="file" name="fileUploads[]" required accept="image/png,image/jpeg,image/webp,image/avif,image/svg+xml"></label> '
                .$buttons('files.upload','files_queue').'</form>';
        }
    }
}
