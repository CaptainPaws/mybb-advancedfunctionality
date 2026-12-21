<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_Adaptivethemeframework as Admin;
use AF_Admin_UI as UI;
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
            return PackageJobs::schedule($db,'package_compare',$actor,compact('inspection','updateOf'));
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
                'mergeSide'=>$request->get_input('mergeSide',\MyBB::INPUT_ARRAY)]);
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
        $id = $request->get_input('packageId');
        if ($id === '' && (!$source || !in_array($type,['family','backup','extension'],true) || ($type === 'extension' && $resources))) {
            $id = \ATF\Packages\PortableGraph::uuid();
        }
        return PackageJobs::schedule($db,'package_prepare_export',$actor,
            compact('type','mode','resources','css','scripts','source','revision','expected','all','id','sign')
            + ['name'=>$request->get_input('packageName'),'author'=>$request->get_input('author'),
                'license'=>$request->get_input('license'),'version'=>$request->get_input('version')]);
    }

    public static function render(object $db,object $request,?array $selected,string $form,string $hidden): void
    {
        if (!$db->table_exists('af_atf_package_results') || !defined('ATF_CATALOG_SCHEMA_ENABLED') || ATF_CATALOG_SCHEMA_ENABLED !== true) return;
        $t = [StudioText::class,'label'];
        $p = TABLE_PREFIX.'af_atf_';
        $actor = (int)$request->user['uid'];
        $import = StudioV1::allowed('import') && StudioV1::allowed('create') && StudioV1::allowed('assets');
        $export = StudioV1::allowed('export') && StudioV1::allowed('assets');
        if (!$import && !$export && !StudioV1::allowed('security')) return;
        $selectedJob = $request->get_input('packageJob',\MyBB::INPUT_INT);
        echo '<details id="atf-studio-portable"'.($selectedJob ? ' open' : '').'><summary>'.$t('portable_title').'</summary>';
        self::publishers($db,$form,$hidden);
        if ($export) {
            echo $form.'>'.$hidden.'<fieldset><legend>'.$t('export').'</legend><label>'.$t('package')
                .' <select name="packageType">';
            foreach (ArchiveV2::TYPES as $type) {
                echo '<option value="'.$type.'"'.($type === 'family' && $selected ? ' selected' : '').'>'.UI::e(ucfirst($type)).'</option>';
            }
            if (StudioV1::allowed('security')) echo '<option value="backup">'.$t('backup').'</option>';
            echo '</select></label>
                <label>'.$t('portable_mode').' <select name="packageMode"><option value="standalone">Standalone</option>
                <option value="linked">Linked</option></select></label>
                <label>'.$t('name').' <input name="packageName" maxlength="191" value="'.UI::e($selected['name'] ?? '').'" required></label>
                <label>'.$t('author').' <input name="author" maxlength="191" required></label>
                <label>'.$t('license').' <input name="license" maxlength="191" required></label>
                <label>'.$t('version').' <input name="version" value="1.0.0" required></label>
                <label>'.$t('portable_id').' <input name="packageId" maxlength="36"></label>';
            if (StudioV1::allowed('security') && PublisherSignature::available()) echo
                '<label><input type="checkbox" name="signPackage" value="1"> '.$t('portable_sign').'</label>';
            if (StudioV1::allowed('css')) echo '<label><input type="checkbox" name="withCss" value="1"> CSS</label>';
            if (StudioV1::allowed('javascript')) echo '<label><input type="checkbox" name="withScripts" value="1"> JavaScript</label>';
            if (StudioV1::allowed('security')) echo '<label><input type="checkbox" name="allFamilies" value="1"> '.$t('portable_all').'</label>';
            echo '<p>'.$t('portable_license').'</p>
                <label>'.$t('portable_revisions').' <select multiple name="resourceRevisions[]" size="7">';
            $rows = $db->write_query("SELECT v.id,v.revision_no,r.slug,r.type FROM {$p}resource_revisions v
                JOIN {$p}resources r ON r.id=v.resource_id WHERE v.status IN ('available','validated')
                AND r.state NOT IN ('archived','quarantined') ORDER BY v.id DESC LIMIT 200",true);
            while ($rows && ($row=$db->fetch_array($rows))) {
                echo '<option value="'.(int)$row['id'].'">'.UI::e($row['slug'].' · '.$row['type'].' #'.$row['revision_no']).'</option>';
            }
            echo '</select></label><button name="studio_action" value="portable.export">'.$t('portable_prepare').'</button></fieldset></form>';
        }
        if ($import) {
            echo $form.' enctype="multipart/form-data">'.$hidden.'<fieldset><legend>'.$t('package_import').'</legend>
                <label>'.$t('package').' <input type="file" name="package" accept=".atftheme" required></label>
                <button name="studio_action" value="portable.upload">'.$t('package_inspect').'</button></fieldset></form>';
        }
        $ops = $db->write_query("SELECT o.id,o.kind,o.state,o.progress,o.diagnostic_id,
            JSON_UNQUOTE(JSON_EXTRACT(o.journal,'$[last].code')) AS reason,r.summary
            FROM {$p}operations o LEFT JOIN {$p}package_results r ON r.operation_id=o.id
            WHERE o.actor={$actor} AND o.kind IN ('package_prepare_export','package_export','package_inspect','package_compare','package_install')
            ORDER BY (o.id={$selectedJob}) DESC,o.id DESC LIMIT 35",true);
        while ($ops && ($op=$db->fetch_array($ops))) {
            $id = (int)$op['id'];
            echo '<details'.($id === $selectedJob ? ' open' : '').'><summary>'.UI::e($op['kind'].' #'.$id.' · ')
                .StudioText::state($op['state']).' · '.(int)$op['progress'].'%</summary>';
            if ($op['reason']) echo '<p role="status">'.UI::e(StudioText::raw(str_replace('atf.','',$op['reason'])).' · '.$op['diagnostic_id']).'</p>';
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
            } elseif ($summary && $op['kind'] === 'package_install' && $import) {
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
                    echo '<li>'.UI::link(Admin::url('studio',['snapshot'=>(int)$draft['id']]),UI::e($draft['slug'])).'</li>';
                }
                echo '</ul>';
            }
            echo '</details>';
        }
        self::catalog($db,$request,$selectedJob);
        echo '</details>';
    }

    private static function publishers(object $db,string $form,string $hidden): void
    {
        if (!StudioV1::allowed('security') || !$db->table_exists('af_atf_package_publishers')) return;
        $t = [StudioText::class,'label'];
        echo '<details><summary>'.$t('portable_publishers').'</summary>';
        if (!PublisherSignature::available()) echo '<p>'.$t('package_sodium').'</p>';
        echo $form.'>'.$hidden.'<input type="hidden" name="publisherDecision" value="record">
            <label>'.$t('portable_public_key').' <input name="publisherKey" required pattern="[a-fA-F0-9]{64}"></label>
            <label>'.$t('name').' <input name="publisherName" required maxlength="120"></label>
            <button name="studio_action" value="portable.publisher">'.$t('save').'</button></form>';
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
        if ($summary['manifest']['type'] !== 'family') return;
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
            <label>'.$t('portable_prior').' <select name="updateOf">'.$options.'</select></label>
            <button name="studio_action" value="portable.compare">'.$t('portable_compare').'</button></form>';
    }

    private static function plan(object $db,array $summary,string $form,string $hidden,int $id,?array $merge = null): void
    {
        $t = [StudioText::class,'label'];
        $meta = $summary['manifest'];
        $plan = $summary['plan'];
        echo '<p>'.UI::e($meta['name'].' · '.$meta['type'].' · '.$meta['version'].' · '.$meta['author'].' · '.$meta['license']).'</p>';
        $signature = PublisherSignature::status($db,$meta,in_array($summary['signature'],['valid','trusted_publisher','unknown_publisher'],true)
            ? 'valid' : $summary['signature']);
        echo '<p>'.$t('portable_signature').' · '.$t('portable_'.$signature).'</p>';
        if (!empty($plan['backup'])) echo '<p>'.$t('backup').' · '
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
            <label>'.$t('new_slug').' <input name="slug" maxlength="96"></label>
            <label>'.$t('portable_strategy').' <select name="resourceStrategy">';
        foreach (['reuse','copy','revision'] as $strategy) echo '<option value="'.$strategy.'">'.$t('portable_'.$strategy).'</option>';
        echo '</select></label>';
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
                echo '<fieldset><legend>'.UI::e($entry['field']).'</legend><select required name="mergeSide['.UI::e($conflictId).']">
                    <option value="">—</option>';
                foreach (['base','local','incoming'] as $side) echo '<option value="'.$side.'">'.$t('portable_'.$side).'</option>';
                echo '</select>';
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
                echo '</fieldset>';
            }
        }
        echo '<label><input type="checkbox" required name="confirmed" value="1"> '.$t('portable_confirm').'</label>
            <button name="studio_action" value="portable.install">'.$t('portable_install').'</button></form>';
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
        // AF has already opened the ACP output wrapper. Attribute output stays escaped and user initiated.
        echo '<a download="atf-'.$id.'.atftheme" href="data:application/zip;base64,'.UI::e(base64_encode($bytes)).'">'
            .StudioText::label('portable_download').'</a>';
    }
}
