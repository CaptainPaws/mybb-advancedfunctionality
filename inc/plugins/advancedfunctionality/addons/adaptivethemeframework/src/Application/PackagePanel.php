<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_Adaptivethemeframework as Admin;
use AF_Admin_UI as UI;
use ATF\Infrastructure\Operations;
use ATF\Packages\ArchiveV2;
use ATF\Packages\PackageJobs;
use ATF\Packages\PublisherSignature;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once __DIR__.'/StudioText.php';
require_once dirname(__DIR__).'/Packages/PackageJobs.php';

final class PackagePanel
{
    public static function handle(object $db,object $request,string $action): array
    {
        $actor = (int)$request->user['uid'];
        if (!defined('ATF_CATALOG_SCHEMA_ENABLED') || ATF_CATALOG_SCHEMA_ENABLED !== true) {
            throw new DomainException('atf.catalog_disabled');
        }
        if ($action === 'portable.library_plan') {
            $installation = $request->get_input('packageJob',\MyBB::INPUT_INT);
            $legacy = $request->get_input('legacyBackup',\MyBB::INPUT_INT);
            if (!$legacy) PackageJobs::info($db,$installation,$actor,'package_install');
            return PackageJobs::schedule($db,'library_restore_plan',$actor,
                compact('installation','legacy') + ['attempt'=>bin2hex(random_bytes(12))]);
        }
        if ($action === 'portable.backup_index_batch') {
            $after = $request->get_input('backupAfter',\MyBB::INPUT_INT);
            $p = TABLE_PREFIX.'af_atf_';
            $rows = \ATF\Packages\PortableGraph::query($db,"SELECT b.operation_id FROM {$p}backups b
                JOIN {$p}operations o ON o.id=b.operation_id AND o.kind='studio_backup' AND o.state='done'
                WHERE b.operation_id > {$after} ORDER BY b.operation_id LIMIT 21");
            $scheduled = $last = 0;
            while ($row=$db->fetch_array($rows)) {
                if ($scheduled === 20) break;
                $last = (int)$row['operation_id'];
                PackageJobs::schedule($db,'backup_reindex',$actor,['legacy'=>$last]);
                $scheduled++;
            }
            return ['status'=>'saved','backupIndexedJobs'=>$scheduled,
                'backupIndexAfter'=>$row && $last ? $last : 0];
        }
        if ($action === 'portable.backup_index') {
            $legacy = $request->get_input('legacyBackup',\MyBB::INPUT_INT);
            if ($legacy < 1) throw new DomainException('atf.backup_missing');
            return PackageJobs::schedule($db,'backup_reindex',$actor,compact('legacy') + ['attempt'=>bin2hex(random_bytes(12))]);
        }
        if ($action === 'portable.library_apply') {
            $planId = $request->get_input('packageJob',\MyBB::INPUT_INT);
            $row = PackageJobs::info($db,$planId,$actor,'library_restore_plan');
            $plan = json_decode($row['summary'],true,64,JSON_THROW_ON_ERROR);
            $hash = $request->get_input('restoreHash');
            if ($request->get_input('confirmed') !== '1' || !hash_equals($plan['hash'],$hash)) {
                throw new DomainException('atf.package_plan_changed');
            }
            $installation = (int)$plan['installation'];
            $legacy = (int)$plan['legacy'];
            $selection = $request->get_input('restoreRows',\MyBB::INPUT_ARRAY);
            if (!$selection || count($selection)>1024) throw new DomainException('atf.backup_library');
            return PackageJobs::schedule($db,'library_restore_apply',$actor,compact('installation','legacy','hash','selection'));
        }
        if ($action === 'portable.provider_apply') {
            require_once dirname(__DIR__).'/Packages/ProviderRestore.php';
            $operation = $request->get_input('packageJob',\MyBB::INPUT_INT);
            $draft = $request->get_input('providerDraft',\MyBB::INPUT_INT);
            $expected = $request->get_input('expectedVersion',\MyBB::INPUT_INT);
            $candidate = \ATF\Packages\ProviderRestore::candidate($db,$actor,$operation,$draft,$expected);
            if ($request->get_input('confirmed') !== '1' || !hash_equals($candidate['hash'],$request->get_input('providerHash'))) {
                throw new DomainException('atf.package_plan_changed');
            }
            $store = new \ATF\Infrastructure\FamilyStore($db);
            return $store->save('families.schema','','',$candidate['slug'],$candidate['revision'],$expected,
                $actor,bin2hex(random_bytes(12)),'','',['config'=>$candidate['config']]);
        }
        if ($action === 'portable.publisher') {
            PublisherSignature::record($db,strtolower(trim($request->get_input('publisherKey'))),
                $request->get_input('publisherName'),$request->get_input('publisherDecision'));
            return ['status'=>'saved'];
        }
        if ($action === 'portable.build_export') {
            $id = $request->get_input('packageJob',\MyBB::INPUT_INT);
            $row = PackageJobs::info($db,$id,$actor,'package_prepare_export');
            $plan = json_decode($row['summary'],true,32,JSON_THROW_ON_ERROR);
            if ((!empty($plan['sign']) && !StudioV1::allowed('security')) || ($plan['manifest']['type'] === 'backup' && !StudioV1::allowed('security'))
                || ($plan['manifest']['capabilities']['customCss'] && !StudioV1::allowed('css'))
                || ($plan['manifest']['capabilities']['privateScripts'] && !StudioV1::allowed('javascript'))) {
                throw new DomainException('atf.package_metadata');
            }
            return PackageJobs::schedule($db,'package_export',$actor,['preparation'=>$id]);
        }
        if ($action === 'portable.upload') return PackageJobs::upload($db,$_FILES['package'] ?? [],$actor);
        if ($action === 'portable.compare') {
            $inspection = $request->get_input('packageJob',\MyBB::INPUT_INT);
            $inspectionRow = PackageJobs::info($db,$inspection,$actor,'package_inspect');
            $meta = json_decode($inspectionRow['summary'],true,64,JSON_THROW_ON_ERROR)['manifest'];
            if (($meta['capabilities']['customCss'] && !StudioV1::allowed('css'))
                || ($meta['capabilities']['privateScripts'] && !StudioV1::allowed('javascript'))) {
                throw new DomainException('atf.package_metadata');
            }
            $updateOf = $request->get_input('updateOf',\MyBB::INPUT_INT);
            PackageJobs::info($db,$updateOf,$actor,'package_install');
            $forumMap = $request->get_input('forumMap',\MyBB::INPUT_ARRAY);
            return PackageJobs::schedule($db,'package_compare',$actor,compact('inspection','updateOf','forumMap'));
        }
        if ($action === 'portable.install') {
            $id = $request->get_input('packageJob',\MyBB::INPUT_INT);
            $row = PackageJobs::info($db,$id,$actor,'package_inspect');
            $summary = json_decode($row['summary'],true,64,JSON_THROW_ON_ERROR);
            $hash = $request->get_input('planHash');
            if ($request->get_input('confirmed') !== '1' || !hash_equals($summary['planHash'],$hash)
                || $summary['plan']['missing'] || $summary['plan']['addons']['required']
                || ($summary['manifest']['type'] === 'backup' && !StudioV1::allowed('security'))
                || ($summary['manifest']['capabilities']['customCss'] && !StudioV1::allowed('css'))
                || ($summary['manifest']['capabilities']['privateScripts'] && !StudioV1::allowed('javascript'))) {
                throw new DomainException('atf.package_plan_changed');
            }
            return PackageJobs::schedule($db,'package_install',$actor,['inspection'=>$id,'planHash'=>$hash,
                'strategy'=>$request->get_input('resourceStrategy'),'resourceChoices'=>$request->get_input('resourceChoices',\MyBB::INPUT_ARRAY),
                'afnRevision'=>$request->get_input('afnRevision'),'slug'=>$request->get_input('slug'),
                'updateOf'=>$request->get_input('updateOf',\MyBB::INPUT_INT),'mergeHash'=>$request->get_input('mergeHash'),
                'mergeSide'=>$request->get_input('mergeSide',\MyBB::INPUT_ARRAY),
                'forumMap'=>$request->get_input('forumMap',\MyBB::INPUT_ARRAY)]);
        }
        $type = $request->get_input('packageType');
        $mode = $request->get_input('packageMode');
        $ids = $request->get_input('resourceRevisions',\MyBB::INPUT_ARRAY);
        if (!in_array($type,[...ArchiveV2::TYPES,'backup'],true) || !in_array($mode,['standalone','linked'],true)
            || count($ids)>220 || ($type === 'backup' && !StudioV1::allowed('security'))) {
            throw new DomainException('atf.package_metadata');
        }
        $resources = [];
        foreach ($ids as $id) {
            if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9]\d{0,17}$/D',(string)$id)) {
                throw new DomainException('atf.package_link');
            }
            $resources[] = (int)$id;
        }
        $css = $request->get_input('withCss') === '1';
        $scripts = $request->get_input('withScripts') === '1';
        if (($css && !StudioV1::allowed('css')) || ($scripts && !StudioV1::allowed('javascript'))) {
            throw new DomainException('atf.package_metadata');
        }
        $sign = $request->get_input('signPackage') === '1';
        if ($sign && (!StudioV1::allowed('security') || !PublisherSignature::available())) {
            throw new DomainException('atf.package_sodium');
        }
        $source = $request->get_input('source');
        $revision = $request->get_input('revision',\MyBB::INPUT_INT);
        $expected = $request->get_input('expectedVersion',\MyBB::INPUT_INT);
        $all = $request->get_input('allFamilies') === '1';
        $history = $type === 'family' && $request->get_input('withHistory') === '1';
        $id = $request->get_input('packageId');
        if ($id === '' && (!$source || !in_array($type,['family','backup','extension'],true) || ($type === 'extension' && $resources))) {
            $id = \ATF\Packages\PortableGraph::uuid();
        }
        return PackageJobs::schedule($db,'package_prepare_export',$actor,
            compact('type','mode','resources','css','scripts','source','revision','expected','all','history','id','sign')
            + ['name'=>$request->get_input('packageName'),'author'=>$request->get_input('author'),
                'license'=>$request->get_input('license'),'version'=>$request->get_input('version')]);
    }

    public static function render(object $db,object $request,?array $selected,string $form,string $hidden): void
    {
        if (!$db->table_exists('af_atf_package_results') || !defined('ATF_CATALOG_SCHEMA_ENABLED') || ATF_CATALOG_SCHEMA_ENABLED !== true) return;
        global $lang;
        $t = [StudioText::class,'label'];
        $p = TABLE_PREFIX.'af_atf_';
        $actor = (int)$request->user['uid'];
        $import = StudioV1::allowed('import') && StudioV1::allowed('create') && StudioV1::allowed('assets');
        $export = StudioV1::allowed('export') && StudioV1::allowed('assets');
        if (!$import && !$export && !StudioV1::allowed('security')) return;
        $selectedJob = $request->get_input('packageJob',\MyBB::INPUT_INT);
        echo '<details id="atf-studio-portable" open><summary>'.$t('portable_title').'</summary>';
        self::publishers($db,$form,$hidden);
        if ($export) {
            echo '<p>'.$t('portable_history_scope').'</p>';
            echo $form.'>'.$hidden.'<fieldset><legend>'.UI::e($lang->atf_studio_workspace_export).'</legend><label>'.UI::e($lang->atf_studio_workspace_package)
                .' <select name="packageType">';
            foreach (ArchiveV2::TYPES as $type) {
                echo '<option value="'.$type.'"'.($type === 'family' && $selected ? ' selected' : '').'>'.$t('package_type_'.$type).'</option>';
            }
            if (StudioV1::allowed('security')) echo '<option value="backup">'.UI::e($lang->atf_studio_workspace_backup).'</option>';
            echo '</select></label>
                <label>'.$t('portable_mode').' <select name="packageMode"><option value="standalone">'.$t('package_mode_standalone').'</option>
                <option value="linked">'.$t('package_mode_linked').'</option></select></label>
                <label>'.UI::e($lang->atf_studio_workspace_name).' <input name="packageName" maxlength="191" value="'.UI::e($selected['name'] ?? '').'" required></label>
                <label>'.UI::e($lang->atf_studio_workspace_author).' <input name="author" maxlength="191" required></label>
                <label>'.UI::e($lang->atf_studio_workspace_license).' <input name="license" maxlength="191" required></label>
                <label>'.UI::e($lang->atf_studio_workspace_version).' <input name="version" value="1.0.0" required></label>
                <label>'.$t('portable_id').' <input name="packageId" maxlength="36"></label>';
            if (StudioV1::allowed('security') && PublisherSignature::available()) echo
                '<label><input type="checkbox" name="signPackage" value="1"> '.$t('portable_sign').'</label>';
            if (StudioV1::allowed('css')) echo '<label><input type="checkbox" name="withCss" value="1"> CSS</label>';
            if (StudioV1::allowed('javascript')) echo '<label><input type="checkbox" name="withScripts" value="1"> JavaScript</label>';
            if ($selected) echo '<label><input type="checkbox" name="withHistory" value="1"> '.$t('portable_family_history').'</label>';
            if (StudioV1::allowed('security')) echo '<label><input type="checkbox" name="allFamilies" value="1"> '.$t('portable_all').'</label>';
            echo '<p>'.$t('portable_license').'</p>
                <label>'.$t('portable_revisions').' <select multiple name="resourceRevisions[]" size="7">';
            require_once __DIR__.'/AssetManager.php';
            $rows = $db->write_query("SELECT v.id,v.revision_no,r.type,
                JSON_UNQUOTE(JSON_EXTRACT(v.passport_json,'$.name')) AS display_name FROM {$p}resource_revisions v
                JOIN {$p}resources r ON r.id=v.resource_id WHERE v.status IN ('available','validated')
                AND r.state NOT IN ('archived','quarantined') ORDER BY v.id DESC LIMIT 200",true);
            while ($rows && ($row=$db->fetch_array($rows))) {
                $type = AssetManager::typeName($row['type']);
                echo '<option value="'.(int)$row['id'].'">'.UI::e(($row['display_name'] ?: $type).' · '.$type)
                    .' #'.(int)$row['revision_no'].'</option>';
            }
            echo '</select></label><button name="studio_action" value="portable.export">'.$t('portable_prepare').'</button></fieldset></form>';
        }
        if ($import) {
            echo $form.' enctype="multipart/form-data">'.$hidden.'<fieldset><legend>'.UI::e($lang->atf_studio_workspace_package_import).'</legend>
                <label>'.UI::e($lang->atf_studio_workspace_package).' <input type="file" name="package" accept=".atftheme" required></label>
                <button name="studio_action" value="portable.upload">'.UI::e($lang->atf_studio_workspace_package_inspect).'</button></fieldset></form>';
        } elseif (StudioV1::granted('import') && !StudioV1::enabled('package_import_enabled')) {
            echo '<p role="status">'.UI::e($lang->atf_studio_workspace_imports_blocked_flag).'</p>';
            $group = af_find_gid(Operations::SETTINGS_GROUP);
            if ($group > 0 && check_admin_permissions(['module'=>'config','action'=>'settings'],false)) {
                echo '<p>'.UI::link('index.php?module=config-settings&action=change&gid='.$group,
                    $lang->atf_studio_limits_link).'</p>';
            }
        }
        $ops = $db->write_query("SELECT o.id,o.kind,o.state,o.progress,o.diagnostic_id,
            JSON_UNQUOTE(JSON_EXTRACT(o.journal,'$[last].code')) AS reason,r.summary
            FROM {$p}operations o LEFT JOIN {$p}package_results r ON r.operation_id=o.id
            WHERE o.actor={$actor} AND o.kind IN ('package_prepare_export','package_export','package_inspect','package_compare','package_install','library_restore_plan','library_restore_apply','backup_reindex')
            ORDER BY (o.id={$selectedJob}) DESC,o.id DESC LIMIT 35",true);
        while ($ops && ($op=$db->fetch_array($ops))) {
            $id = (int)$op['id'];
            echo '<details'.($id === $selectedJob ? ' open' : '').'><summary>'.StudioText::job($op['kind']).' #'.$id.' · '
                .UI::e(StudioText::state($op['state'])).' · '.(int)$op['progress'].'%</summary>';
            if ($op['reason']) {
                $reason = 'atf_studio_reason_'.str_replace('atf.','',$op['reason']);
                echo '<p role="status">'.UI::e($lang->{$reason} ?? $lang->atf_studio_result_unavailable)
                    .'</p><details><summary>'.$t('catalog_technical').'</summary><p>'
                    .UI::e($op['reason'].' · '.$op['diagnostic_id']).'</p></details>';
            }
            $summary = $op['state'] === 'done' ? json_decode($op['summary'] ?? '{}',true,64,JSON_THROW_ON_ERROR) : [];
            if ($summary && $op['kind'] === 'package_export' && $export) {
                echo '<p>'.UI::e($summary['name'].' · '.$summary['version'].' · '.$summary['license'].' · '.$summary['bytes'].' B').'</p>';
                echo UI::link(Admin::url('studio_package_download',['packageJob'=>$id]),$t('portable_download'));
            } elseif ($summary && $op['kind'] === 'package_prepare_export' && $export) {
                echo '<p>'.UI::e($summary['manifest']['name'].' · '.$summary['manifest']['mode'].' · '.$summary['bytes'].' B').'</p><ul>';
                foreach ($summary['dependencies'] as $ref=>$node) {
                    echo '<li>'.UI::e($ref.' · '.$node['type'].' · '.$node['owner'].' · '.$node['license']
                        .' · '.($node['bundled'] ? 'Standalone' : 'Linked')).'</li>';
                }
                echo '</ul>'.$form.'>'.$hidden.'<input type="hidden" name="packageJob" value="'.$id.'">
                    <button name="studio_action" value="portable.build_export">'.$t('portable_build').'</button></form>';
            } elseif ($summary && $op['kind'] === 'package_inspect' && $import) {
                self::plan($db,$summary,$form,$hidden,$id);
                self::compareForm($db,$summary,$form,$hidden,$id,$actor);
            } elseif ($summary && $op['kind'] === 'package_compare' && $import) {
                $inspection = (int)$summary['inspection'];
                $input = PackageJobs::info($db,$inspection,$actor,'package_inspect');
                self::plan($db,json_decode($input['summary'],true,64,JSON_THROW_ON_ERROR),$form,$hidden,$inspection,$summary);
            } elseif ($summary && $op['kind'] === 'library_restore_plan' && $import && StudioV1::allowed('security')) {
                self::libraryPlan($form,$hidden,$summary,$id);
            } elseif ($summary && $op['kind'] === 'library_restore_apply' && StudioV1::allowed('security')) {
                echo '<p>'.$t('portable_library_done').' · '.count($summary['applied']).'</p>';
            } elseif ($summary && $op['kind'] === 'backup_reindex' && StudioV1::allowed('security')) {
                echo '<p>'.$t('portable_index_backup').' · '.(int)$summary['pins'].' · '.(int)$summary['digests'].'</p>';
                if ($summary['unresolved'] || !$summary['legacyKnown']) echo '<p>'.$t('portable_index_incomplete').'</p>';
            } elseif ($summary && $op['kind'] === 'package_install' && $import) {
                if (!empty($summary['backupSettings']['libraries']) && StudioV1::allowed('security')) {
                    echo $form.'>'.$hidden.'<input type="hidden" name="packageJob" value="'.$id.'">
                        <button name="studio_action" value="portable.library_plan">'.$t('portable_library_plan').'</button></form>';
                }
                $meta = $summary['manifest'];
                echo '<p>'.UI::e($meta['name'].' · '.$meta['type'].' · '.$meta['version'].' · '.$meta['author'].' · '.$meta['license']).'</p>';
                echo '<ul>';
                foreach (($summary['inactiveComponents'] ?? []) as $ref=>$sections) {
                    foreach ($sections as $section=>$components) {
                        echo '<li>'.$t('portable_optional').' · '.UI::e($ref.' · '.$section.' · '.implode(', ',$components)).'</li>';
                    }
                }
                $resources = $summary['resources'];
                if ($resources) {
                    $ids = implode(',',array_map('intval',$resources));
                    $query = $db->write_query("SELECT id,resource_id FROM {$p}resource_revisions WHERE id IN ({$ids})",true);
                    $identities = [];
                    while ($query && ($resource=$db->fetch_array($query))) $identities[(int)$resource['id']] = (int)$resource['resource_id'];
                    foreach ($resources as $ref=>$revision) {
                        $asset = $identities[$revision] ?? null;
                        echo '<li>'.($asset ? UI::link(Admin::url('studio',
                            ['resource'=>$asset,'inspectRevision'=>(int)$revision]),$ref) : UI::e($ref)).'</li>';
                    }
                }
                foreach ($summary['drafts'] as $draft) {
                    echo '<li>'.UI::link(Admin::url('studio',['snapshot'=>(int)$draft['id']]),UI::e($draft['slug']));
                    if (!empty($summary['inactiveComponents'])
                        && StudioV1::canEditSchema() && StudioV1::allowed('preview')) {
                        echo ' '.UI::link(Admin::url('studio',['snapshot'=>(int)$draft['id'],'providerPreview'=>$id]),
                            $t('portable_provider_preview'));
                    }
                    echo '</li>';
                }
                echo '</ul>';
            }
            echo '</details>';
        }
        self::catalog($db,$request,$selectedJob);
        echo '</details>';
    }

    private static function libraryPlan(string $form,string $hidden,array $plan,int $operation): void
    {
        $t = [StudioText::class,'label'];
        echo $form.'>'.$hidden.'<fieldset><legend>'.$t('portable_library_plan').'</legend>
            <input type="hidden" name="packageJob" value="'.$operation.'">
            <input type="hidden" name="restoreHash" value="'.UI::e($plan['hash']).'">';
        foreach ($plan['diff'] as $id=>$entry) {
            echo '<details><summary>'.UI::e($entry['kind'].' / '.$entry['section'].' / '.$entry['key']).'</summary>';
            if ($entry['error'] !== '') echo '<p>'.$t('library_asset').'</p>';
            else echo '<label><input type="checkbox" name="restoreRows[]" value="'.UI::e($id).'"> '.$t('portable_restore_choice').'</label>';
            echo '<details><summary>'.$t('catalog_technical').'</summary>';
            foreach (['existing'=>'portable_local','next'=>'portable_base'] as $field=>$label) {
                echo '<p>'.$t($label).'</p><pre>'.UI::e(json_encode($entry[$field],
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)).'</pre>';
            }
            echo '</details></details>';
        }
        if (!$plan['diff']) echo '<p>'.$t('portable_library_unchanged').'</p>';
        else echo '<label><input type="checkbox" required name="confirmed" value="1"> '.$t('portable_confirm').'</label>
            <button name="studio_action" value="portable.library_apply">'.$t('portable_install').'</button>';
        echo '</fieldset></form>';
    }

    public static function providerPreview(object $db,object $request,array $selected,string $form,string $hidden): ?array
    {
        $operation = $request->get_input('providerPreview',\MyBB::INPUT_INT);
        if (!$operation || !StudioV1::canEditSchema() || !StudioV1::allowed('preview') || !StudioV1::allowed('import')) return null;
        require_once dirname(__DIR__).'/Packages/ProviderRestore.php';
        $t = [StudioText::class,'label'];
        try {
            $candidate = \ATF\Packages\ProviderRestore::candidate($db,(int)$request->user['uid'],$operation,
                (int)$selected['id'],(int)$selected['edit_version']);
        } catch (DomainException $error) {
            echo '<p role="status">'.$t('portable_provider_pending').'</p>';
            return null;
        }
        echo $form.'>'.$hidden.'<fieldset><legend>'.$t('portable_provider_preview').'</legend>
            <p>'.UI::e(implode(', ',$candidate['active'])).'</p>';
        if ($candidate['pending']) echo '<p>'.$t('portable_provider_pending').' · '.UI::e(implode(', ',$candidate['pending'])).'</p>';
        echo '<input type="hidden" name="packageJob" value="'.$operation.'">
            <input type="hidden" name="providerDraft" value="'.(int)$selected['id'].'">
            <input type="hidden" name="providerHash" value="'.UI::e($candidate['hash']).'">
            <label><input type="checkbox" required name="confirmed" value="1"> '.$t('portable_confirm').'</label>
            <button name="studio_action" value="portable.provider_apply">'.$t('portable_install').'</button></fieldset></form>';
        return $candidate['view'];
    }

    private static function publishers(object $db,string $form,string $hidden): void
    {
        global $lang;
        if (!StudioV1::allowed('security') || !$db->table_exists('af_atf_package_publishers')) return;
        $t = [StudioText::class,'label'];
        echo '<details><summary>'.$t('portable_publishers').'</summary>';
        if (!PublisherSignature::available()) echo '<p>'.$t('package_sodium').'</p>';
        echo $form.'>'.$hidden.'<input type="hidden" name="publisherDecision" value="record">
            <label>'.$t('portable_public_key').' <input name="publisherKey" required pattern="[a-fA-F0-9]{64}"></label>
            <label>'.UI::e($lang->atf_studio_workspace_name).' <input name="publisherName" required maxlength="120"></label>
            <button name="studio_action" value="portable.publisher">'.UI::e($lang->atf_studio_workspace_save).'</button></form>';
        $p = TABLE_PREFIX.'af_atf_package_publishers';
        $rows = $db->write_query("SELECT public_key,label,trusted FROM {$p} ORDER BY label,public_key LIMIT 200",true);
        while ($rows && ($row=$db->fetch_array($rows))) {
            $trusted = (int)$row['trusted'] === 1;
            echo $form.'>'.$hidden.'<input type="hidden" name="publisherKey" value="'.UI::e($row['public_key']).'">
                <input type="hidden" name="publisherDecision" value="'.($trusted ? 'revoke' : 'trust').'">
                <span>'.UI::e($row['label']).' <code>'.UI::e($row['public_key']).'</code></span>
                <button name="studio_action" value="portable.publisher">'
                .$t($trusted ? 'portable_revoke' : 'portable_trust').'</button></form>';
        }
        echo '</details>';
    }

    private static function catalog(object $db,object $request,int $selectedJob): void
    {
        $t = [StudioText::class,'label'];
        $p = TABLE_PREFIX.'af_atf_';
        $before = max(0,$request->get_input('packageBefore',\MyBB::INPUT_INT));
        $limit = $before ? "AND o.id<{$before}" : '';
        $rows = $db->write_query("SELECT o.id,r.result_digest,r.summary FROM {$p}operations o
            JOIN {$p}package_results r ON r.operation_id=o.id
            WHERE o.state='done' AND o.kind='package_install' {$limit} ORDER BY o.id DESC LIMIT 31",true);
        if (!$rows) return;
        echo '<details'.($before ? ' open' : '').'><summary>'.$t('portable_catalog').'</summary><ul>';
        $count = $last = 0;
        while ($row = $db->fetch_array($rows)) {
            if (++$count > 30) break;
            $last = (int)$row['id'];
            $item = json_decode($row['summary'],true,64,JSON_THROW_ON_ERROR);
            $meta = $item['manifest'];
            echo '<li><strong>'.UI::e($meta['name']).'</strong> · '.UI::e(implode(' · ',[$meta['type'],$meta['version'],
                $meta['author'],$meta['license'],$meta['id']])).' · <code>'.UI::e($row['result_digest']).'</code>';
            if (!empty($item['updatedFrom'])) echo ' · '.$t('portable_prior').' #'.(int)$item['updatedFrom'];
            echo '<ul>';
            foreach ($item['drafts'] as $draft) {
                echo '<li>'.UI::link(Admin::url('studio',['snapshot'=>(int)$draft['id']]),$draft['slug']).'</li>';
            }
            foreach ($item['resources'] as $ref=>$revision) {
                echo '<li>'.UI::e($ref).' <code>#'.(int)$revision.'</code></li>';
            }
            echo '</ul></li>';
        }
        echo '</ul>';
        if ($count > 30) echo UI::link(Admin::url('studio',['packageBefore'=>$last,'packageJob'=>$selectedJob]),$t('portable_older'));
        echo '</details>';
    }

    private static function compareForm(object $db,array $summary,string $form,string $hidden,int $id,int $actor): void
    {
        if ($summary['manifest']['type'] !== 'family' || $summary['plan']['missing'] || $summary['plan']['addons']['required']) return;
        $p = TABLE_PREFIX.'af_atf_';
        $uuid = $db->escape_string($summary['manifest']['id']);
        $rows = $db->write_query("SELECT o.id,JSON_UNQUOTE(JSON_EXTRACT(r.summary,'$.manifest.version')) AS version
            FROM {$p}operations o JOIN {$p}package_results r ON r.operation_id=o.id
            WHERE o.actor={$actor} AND o.kind='package_install' AND o.state='done'
            AND JSON_UNQUOTE(JSON_EXTRACT(r.summary,'$.manifest.id'))='{$uuid}' ORDER BY id DESC LIMIT 30",true);
        if (!$rows) return;
        $options = '';
        while ($row=$db->fetch_array($rows)) $options .= '<option value="'.(int)$row['id'].'">#'.(int)$row['id']
            .' · '.UI::e($row['version']).'</option>';
        if ($options === '') return;
        $t = [StudioText::class,'label'];
        echo $form.'>'.$hidden.'<input type="hidden" name="packageJob" value="'.$id.'">
            <label>'.$t('portable_prior').' <select name="updateOf">'.$options.'</select></label>';
        self::forumMapping($summary['plan']['forums'] ?? []);
        echo '<button name="studio_action" value="portable.compare">'.$t('portable_compare').'</button></form>';
    }

    private static function plan(object $db,array $summary,string $form,string $hidden,int $id,?array $merge = null): void
    {
        global $lang;
        $t = [StudioText::class,'label'];
        $meta = $summary['manifest'];
        $plan = $summary['plan'];
        echo '<p>'.UI::e($meta['name'].' · '.$meta['type'].' · '.$meta['version'].' · '.$meta['author'].' · '.$meta['license']).'</p>';
        $signature = PublisherSignature::status($db,$meta,in_array($summary['signature'],['valid','trusted_publisher','unknown_publisher'],true)
            ? 'valid' : $summary['signature']);
        echo '<p>'.$t('portable_signature').' · '.$t('portable_'.$signature).'</p>';
        if (!empty($plan['backup'])) echo '<p>'.UI::e($lang->atf_studio_workspace_backup).' · '
            .UI::e(implode(', ',$plan['backup']['libraries'])).' · '.(int)$plan['backup']['imports'].'</p>';
        echo '<ul>';
        foreach ($plan['resources'] as $ref=>$item) {
            $status = $item['installed'] ? 'reuse' : ($item['bundled'] ? ($item['target'] ? 'conflict' : 'new') : 'missing');
            echo '<li>'.UI::e($item['name'].' · '.$ref.' · '.$item['license']).' · '.$t('portable_'.$status).'</li>';
        }
        foreach ($plan['addons']['optional'] as $addon) echo '<li>'.$t('portable_optional').' · '.UI::e($addon).'</li>';
        echo '</ul>';
        if ($plan['missing'] || $plan['addons']['required']) {
            echo '<p role="alert">'.$t('portable_missing').' · '.UI::e(implode(', ',[...$plan['missing'],...$plan['addons']['required']])).'</p>';
            return;
        }
        echo $form.'>'.$hidden.'<input type="hidden" name="packageJob" value="'.$id.'">
            <input type="hidden" name="planHash" value="'.UI::e($summary['planHash']).'">
            <label>'.UI::e($lang->atf_studio_workspace_new_slug).' <input name="slug" maxlength="96"></label>
            <label>'.$t('portable_strategy').' <select name="resourceStrategy">';
        foreach (['reuse','copy','revision'] as $strategy) echo '<option value="'.$strategy.'">'.$t('portable_'.$strategy).'</option>';
        echo '</select></label>';
        self::forumMapping($plan['forums'] ?? [],$merge ? ($merge['forumMap'] ?? []) : null);
        $conflicts = [];
        foreach ($plan['resources'] as $ref=>$node) {
            if (!$node['bundled'] || !$node['target']) continue;
            $conflicts[$ref] = $node['name'].' · '.$ref;
        }
        foreach ($conflicts as $uuid=>$name) {
            echo '<label>'.UI::e($name).' <select name="resourceChoices['.UI::e($uuid).']">
                <option value="">'.$t('portable_default').'</option>';
            foreach (['reuse','copy','revision'] as $strategy) echo '<option value="'.$strategy.'">'.$t('portable_'.$strategy).'</option>';
            echo '</select></label>';
        }
        if (!empty($plan['afn']['target']) && $plan['afn']['source']) {
            echo '<label><input type="checkbox" name="afnRevision" value="'.UI::e($plan['afn']['target']).'"> '
                .$t('portable_bind_afn').' <code>'.UI::e($plan['afn']['target']).'</code></label>';
        }
        if ($merge) {
            echo '<input type="hidden" name="updateOf" value="'.(int)$merge['updateOf'].'">
                <input type="hidden" name="mergeHash" value="'.UI::e($merge['hash']).'">';
            foreach ($merge['conflicts'] as $conflictId=>$entry) {
                $path = $entry['path'];
                $field = $entry['field'];
                if (array_slice($path,1,2) === ['defaults','forumVisual']) {
                    $target = $path[3] ?? '';
                    $field = $plan['forums']['destination'][$target] ?? StudioText::raw('portable_forum_mapping');
                    $property = isset($path[4]) ? ($lang->{'atf_studio_panel_policy_'.$path[4]} ?? '') : '';
                    if ($property !== '') $field .= ' · '.$property;
                }
                echo '<fieldset><legend>'.UI::e($field).'</legend><label>'.$t('portable_merge_choice')
                    .' <select required name="mergeSide['.UI::e($conflictId).']">
                    <option value="">—</option>';
                foreach (['base','local','incoming'] as $side) echo '<option value="'.$side.'">'.$t('portable_'.$side).'</option>';
                echo '</select></label><details><summary>'.$t('catalog_technical').'</summary>';
                foreach (['base','local','incoming'] as $side) {
                    echo '<p>'.$t('portable_'.$side).'</p>';
                    if (array_slice($entry['path'],-2) === ['extensions','javascript']) {
                        if (!StudioV1::allowed('javascript')) continue;
                        foreach (array_slice((array)$entry[$side],0,8) as $script) {
                            try {
                                $src = \ATF\Infrastructure\Storage::configured()->readPrivate($script['digest'],32768);
                                echo '<details><summary>'.UI::e($script['id'].' · '.$script['digest']).'</summary><pre>'
                                    .UI::e($src).'</pre></details>';
                            } catch (\Throwable $error) {
                                echo '<p>'.$t('expert_scripts_storage').'</p>';
                            }
                        }
                    } elseif (array_slice($entry['path'],-2) !== ['extensions','css'] || StudioV1::allowed('css')) {
                        echo '<pre>'.UI::e(json_encode($entry[$side],
                            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)).'</pre>';
                    }
                }
                echo '</details></fieldset>';
            }
        }
        echo '<label><input type="checkbox" required name="confirmed" value="1"> '.$t('portable_confirm').'</label>
            <button name="studio_action" value="portable.install">'.$t('portable_install').'</button></form>';
    }

    private static function forumMapping(array $forums, ?array $confirmed = null): void
    {
        if (!empty($forums['source'])) {
            $t = [StudioText::class,'label'];
            echo '<fieldset><legend>'.$t('portable_forum_mapping').'</legend><p>'.$t('portable_forum_mapping_help').'</p>';
            foreach ($forums['source'] as $key=>$label) {
                if ($confirmed !== null) {
                    $target = $confirmed[$key] ?? '';
                    echo '<p>'.UI::e($label).' → '.($target === 'skip' ? $t('portable_forum_skip')
                        : UI::e($forums['destination'][$target] ?? '')).'</p>'
                        .'<input type="hidden" name="forumMap['.UI::e($key).']" value="'.UI::e($target).'">';
                    continue;
                }
                echo '<label>'.UI::e($label).' <select required name="forumMap['.UI::e($key).']">'
                    .'<option value="">'.$t('portable_forum_choose').'</option><option value="skip">'.$t('portable_forum_skip').'</option>';
                foreach ($forums['destination'] as $target=>$path) {
                    if (strstr($key,':',true) === strstr($target,':',true)) {
                        echo '<option value="'.UI::e($target).'">'.UI::e($path).'</option>';
                    }
                }
                echo '</select></label>';
            }
            echo '</fieldset>';
        }
    }

    public static function download(object $db,object $request): void
    {
        if (!StudioV1::allowed('export') || !StudioV1::allowed('assets')) throw new DomainException('atf.package_metadata');
        $id = $request->get_input('packageJob',\MyBB::INPUT_INT);
        $row = PackageJobs::info($db,$id,(int)$request->user['uid'],'package_export');
        $summary = json_decode($row['summary'],true,64,JSON_THROW_ON_ERROR);
        if (($summary['type'] === 'backup' && !StudioV1::allowed('security'))
            || ($summary['capabilities']['customCss'] && !StudioV1::allowed('css'))
            || ($summary['capabilities']['privateScripts'] && !StudioV1::allowed('javascript'))) {
            throw new DomainException('atf.package_metadata');
        }
        $bytes = \ATF\Infrastructure\Storage::configured()->readPrivate($row['result_digest'],16777216);
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="atf-'.$id.'.atftheme"');
        echo $bytes;
    }
}
