<?php
declare(strict_types=1);

namespace ATF\Application;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

final class StudioV1
{
    private const RULES = [
        'view' => [], 'preview' => ['preview_enabled'], 'create' => ['custom_families_enabled'], 'edit' => ['custom_families_enabled'],
        'assets' => [], 'css' => ['expert_mode_enabled'], 'templates' => ['expert_mode_enabled'],
        'javascript' => ['expert_mode_enabled'],
        'accept' => [], 'publish' => ['publication_enabled'], 'publish_trusted' => ['runtime_v2_enabled', 'trusted_js_enabled'],
        'rollback' => ['publication_enabled'], 'import' => ['package_import_enabled'],
        'export' => [], 'delete' => [], 'security' => [],
    ];

    public static function enabled(string $key): bool
    {
        if ($key === 'publication_enabled') {
            return defined('ATF_STUDIO_PUBLICATION_ENABLED') && ATF_STUDIO_PUBLICATION_ENABLED === true
                && defined('ATF_STORAGE_VERIFIED') && ATF_STORAGE_VERIFIED === true
                && defined('ATF_STUDIO_WORKER_ENABLED') && ATF_STUDIO_WORKER_ENABLED === true;
        }
        // Deployment gates cannot be bypassed by a profile or a request flag.
        if (!in_array($key, ['studio_enabled', 'custom_families_enabled', 'preview_enabled', 'expert_mode_enabled', 'package_import_enabled'], true)) {
            return $key === 'legacy_adapters_enabled';
        }
        $defaults = ['studio_enabled', 'custom_families_enabled', 'preview_enabled'];
        if (defined('ATF_STUDIO_FLAGS')) {
            if (!is_array(ATF_STUDIO_FLAGS)) return false;
            if (array_key_exists($key, ATF_STUDIO_FLAGS)) return ATF_STUDIO_FLAGS[$key] === true;
        }
        return in_array($key, $defaults, true);
    }

    /** Called exclusively from the AF index controller after its native ACP check. */
    public static function allowed(string $permission): bool
    {
        if (!self::granted($permission)) return false;
        foreach (self::RULES[$permission] as $key) {
            if (!self::enabled($key)) {
                return false;
            }
        }
        return true;
    }

    public static function granted(string $permission): bool
    {
        global $mybb;
        if (!self::enabled('studio_enabled') || empty($mybb->usergroup['cancp'])
            || !isset(self::RULES[$permission]) || !function_exists('check_admin_permissions')
            || !function_exists('advancedfunctionality_admin_permissions')) {
            return false;
        }

        $registered = advancedfunctionality_admin_permissions()['permissions'] ?? [];
        foreach (array_unique(['index', 'atf_studio_view', 'atf_studio_'.$permission]) as $action) {
            // MyBB permits unknown actions, so require registration before checking access.
            if (empty($registered[$action])
                || !check_admin_permissions(['module' => 'advancedfunctionality', 'action' => $action], false)) {
                return false;
            }
        }
        return true;
    }

    private static function mediaEnabled(): bool
    {
        return defined('ATF_MEDIA_ENABLED') && ATF_MEDIA_ENABLED === true;
    }

    private static function creationInput(object $request): array
    {
        $input = ['description'=>$request->get_input('description')];
        $defaults = [];
        foreach (['palette','background','header'] as $role) {
            $defaults[$role] = $request->get_input($role.'Revision', \MyBB::INPUT_INT);
        }
        if (array_filter($defaults)) {
            $reference = $request->get_input('referenceFamily', \MyBB::INPUT_INT);
            if (!self::allowed('assets') || $reference < 1 || min($defaults) < 1
                || $request->get_input('confirmDefaults') !== '1') {
                throw new \DomainException('atf.invalid_default');
            }
            $input += ['initial'=>$defaults,'referenceFamily'=>$reference];
        }
        return $input;
    }

    public static function canEditSchema(): bool
    {
        return self::allowed('edit') && self::allowed('css') && self::allowed('templates') && self::allowed('assets');
    }

    private static function canReplay(string $action): bool
    {
        return in_array($action, \ATF\Infrastructure\FamilyStore::HISTORY_ACTIONS, true)
            && match ($action) {
                'families.template' => self::allowed('templates'),
                'families.css' => self::allowed('css'),
                'families.javascript' => self::allowed('javascript'),
                'families.schema' => self::canEditSchema(),
                'families.restore', 'backup.restore' => self::allowed('security') && self::allowed('assets'),
                'families.defaults', 'fonts.assign', 'fonts.reset' => self::allowed('assets'),
                default => true,
            };
    }

    public static function dispatch(): array
    {
        global $mybb, $lang, $db;
        $diagnostic = bin2hex(random_bytes(12));
        $status = 403;
        $data = null;
        $action = $mybb->get_input('studio_action');
        $permission = null;
        if (self::allowed('view')) {
            if ($action === 'capabilities' && $mybb->request_method === 'get') {
                $status = 200;
                $data = ['version' => 1, 'label' => $lang->atf_studio_title,
                    'permissions' => array_values(array_filter(array_keys(self::RULES), [self::class, 'allowed']))];
            } elseif ($action === 'component.fragment' && $mybb->request_method === 'get' && self::allowed('preview')) {
                try {
                    require_once dirname(__DIR__).'/Components/VisualContract.php';
                    $html = \ATF\Components\VisualContract::preview($mybb->get_input('component'),
                        $mybb->get_input('variants'), $mybb->get_input('sizes'), $mybb->get_input('states'), 'fragment', $mybb->get_input('state2') !== $mybb->get_input('states')
                            ? $mybb->get_input('state2') : '');
                    if ($html !== '') {
                        require_once __DIR__.'/ForumPreview.php';
                        $html = ForumPreview::inert($html);
                    }
                    $status = $html === '' ? 422 : 200;
                    $data = $html === '' ? ['reason'=>'atf.preview_fragment', 'message'=>$lang->atf_studio_fragment_unavailable]
                        : ['fragment'=>$html];
                } catch (\Throwable $error) {
                    $status = 503;
                    error_log('[ATF] '.$diagnostic.' component.fragment '.$error::class);
                }
            } elseif ($action === 'migration.plan' && $mybb->request_method === 'get' && self::allowed('security')) {
                try {
                    require_once dirname(__DIR__).'/Migration/Inventory.php';
                    $data = \ATF\Migration\Inventory::dryRun($db);
                    $status = 200;
                } catch (\Throwable $error) {
                    $status = 503;
                }
            } elseif ($action === 'asset.thumbnail' && $mybb->request_method === 'get' && self::allowed('assets')) {
                try {
                    require_once __DIR__.'/AssetManager.php';
                    $thumbnail = AssetManager::thumbnail($db,$mybb->get_input('revisionId', \MyBB::INPUT_INT));
                    $status = $thumbnail === null ? 404 : 200;
                    if ($thumbnail !== null) $data = ['image'=>$thumbnail];
                } catch (\Throwable $error) {
                    $status = 503;
                }
            } elseif ($action === 'families.creation_defaults' && $mybb->request_method === 'get'
                && self::allowed('create') && self::allowed('assets')) {
                try {
                    require_once dirname(__DIR__).'/Assets/Catalog.php';
                    require_once dirname(__DIR__).'/Assets/Compatibility.php';
                    $compatibility = new \ATF\Assets\Compatibility(new \ATF\Assets\Catalog($db));
                    $data = ['options'=>array_filter($compatibility->matrix(
                        $mybb->get_input('referenceFamily', \MyBB::INPUT_INT), true),
                        static fn(array $entry): bool => $entry['selectable']
                            && in_array($entry['role'], ['palette','background','header'], true))];
                    $status = 200;
                } catch (\Throwable $error) {
                    $status = 503;
                }
            } elseif ($action === 'fonts.list' && $mybb->request_method === 'get' && self::allowed('assets')) {
                require_once dirname(__DIR__).'/Assets/EditorFonts.php';
                try {
                    $page = max(1, $mybb->get_input('page', \MyBB::INPUT_INT));
                    $data = \ATF\Assets\EditorFonts::listing($page);
                    $status = 200;
                } catch (\Throwable $error) {
                    $status = 503;
                }
            } elseif ($action === 'diagnostics' && $mybb->request_method === 'get' && self::allowed('security')) {
                require_once __DIR__.'/Diagnostics.php';
                try {
                    $data = Diagnostics::snapshot($db);
                    $status = 200;
                } catch (\Throwable $error) {
                    $status = 503;
                    error_log('[ATF] '.$diagnostic.' diagnostics '.$error::class);
                }
            } elseif ($mybb->request_method === 'post'
                && $mybb->get_input('my_post_key') !== ''
                && verify_post_check($mybb->get_input('my_post_key'), true)) {
                $permission = match ($action) {
                    'families.create', 'families.clone', 'families.inherit' => 'create',
                    'package.inspect', 'package.apply' => self::allowed('edit') ? 'import' : 'forbidden',
                    'backup.create' => self::allowed('security') ? 'export' : 'forbidden',
                    'families.restore', 'backup.restore' => self::allowed('security') && self::allowed('assets') ? 'edit' : 'forbidden',
                    'package.palette' => 'export',
                    'portable.publisher' => 'security',
                    'portable.library_plan', 'portable.library_apply', 'portable.backup_index', 'portable.backup_index_batch' => self::allowed('import') && self::allowed('assets') ? 'security' : 'forbidden',
                    'portable.provider_apply' => self::canEditSchema() && self::allowed('preview') && self::allowed('import') ? 'edit' : 'forbidden',
                    'portable.export', 'portable.build_export' => self::allowed('assets') ? 'export' : 'forbidden',
                    'portable.upload', 'portable.compare', 'portable.install' => self::allowed('assets') && self::allowed('create') ? 'import' : 'forbidden',
                    'script.grant', 'script.revoke' => 'security',
                    'migration.library' => self::allowed('assets') ? 'security' : 'forbidden',
                    'migration.seed' => self::allowed('create') ? 'security' : 'forbidden',
                    'migration.preferences', 'migration.snapshot', 'migration.rollback' => 'security',
                    'build.publish' => 'publish', 'build.rollback' => 'rollback',
                    'build.system_preview' => self::allowed('preview') ? 'security' : 'forbidden',
                    'build.system' => self::allowed('security') && self::allowed('assets') && self::allowed('preview') ? 'edit' : 'forbidden',
                    'build.accept' => 'accept',
                    'preview.document' => 'preview',
                    'preview.visual' => self::allowed('preview') ? 'edit' : 'forbidden',
                    'families.visual', 'families.policy' => 'edit',
                    'preview.policy' => self::allowed('preview') ? 'edit' : 'forbidden',
                    'preview.tokens' => 'edit',
                    'recipes.preview' => self::allowed('preview') ? 'edit' : 'forbidden',
                    'families.recipe', 'families.layout', 'families.edit', 'families.rename', 'draft.history', 'build.cancel' => 'edit',
                    'build.checkpoint' => 'edit',
                    'build.compile' => self::allowed('preview') ? 'edit' : 'forbidden',
                    'fonts.assign', 'fonts.reset', 'families.defaults' => self::allowed('assets') ? 'edit' : 'forbidden',
                    'media.source' => self::allowed('templates') && self::mediaEnabled() ? 'assets' : 'forbidden',
                    'media.submit', 'media.reprocess_svg', 'media.admit' => self::mediaEnabled() ? 'assets' : 'forbidden',
                    'families.template' => self::allowed('templates') ? 'edit' : 'forbidden',
                    'preview.template' => self::allowed('templates') && self::allowed('preview') ? 'edit' : 'forbidden',
                    'families.css' => self::allowed('css') ? 'edit' : 'forbidden',
                    'families.javascript' => self::allowed('javascript') ? 'edit' : 'forbidden',
                    'families.schema' => self::canEditSchema() ? 'edit' : 'forbidden',
                    'preview.schema' => self::canEditSchema() && self::allowed('preview') ? 'edit' : 'forbidden',
                    'preview.css' => self::allowed('css') && self::allowed('preview') ? 'edit' : 'forbidden',
                    'asset.cleanup' => self::allowed('delete') ? 'assets' : 'forbidden',
                    'collection.create', 'collection.add', 'collection.rename', 'collection.remove', 'asset.create', 'asset.append', 'asset.retire', 'asset.copy', 'asset.tags', 'compatibility.prepare', 'compatibility.review' => 'assets',
                    default => null,
                };
                if ($permission === null) {
                    $status = 404;
                } elseif (self::allowed($permission)) {
                    $status = 503;
                    require_once dirname(__DIR__).'/Infrastructure/StudioSchema.php';
                    if (defined('ATF_STUDIO_SCHEMA_ENABLED') && ATF_STUDIO_SCHEMA_ENABLED === true
                        && !\ATF\Infrastructure\StudioSchema::missing($db)) {
                        require_once dirname(__DIR__).'/Infrastructure/FamilyStore.php';
                        try {
                            if (in_array($action, ['families.recipe','recipes.preview'], true)
                                && ($mybb->get_input('materialRevision', \MyBB::INPUT_INT)
                                    || $mybb->get_input('recipeRevision', \MyBB::INPUT_INT)
                                    || $mybb->get_input('textureRevision', \MyBB::INPUT_INT)
                                    || $mybb->get_input('accentRevision', \MyBB::INPUT_INT))
                                && !self::allowed('assets')) {
                                throw new \DomainException('atf.build_missing_resource');
                            }
                            if (in_array($action,['families.visual','preview.visual','families.policy','preview.policy'],true)) {
                                require_once __DIR__.'/ComponentEditor.php';
                                $store = new \ATF\Infrastructure\FamilyStore($db);
                                $source = $mybb->get_input('source');
                                $revision = $mybb->get_input('revision',\MyBB::INPUT_INT);
                                $expected = $mybb->get_input('expectedVersion',\MyBB::INPUT_INT);
                                $policy = str_ends_with($action,'.policy');
                                if ($policy) require_once __DIR__.'/PolicyEditor.php';
                                $input = $policy ? PolicyEditor::input($mybb) : ComponentEditor::input($mybb);
                                if (str_starts_with($action,'families.')) {
                                    $data = $store->save($action,'','',$source,$revision,$expected,
                                        (int)$mybb->user['uid'],$diagnostic,'','',$input);
                                } else {
                                    require_once __DIR__.'/Playground.php';
                                    $view = $store->previewVisual($source,$revision,$expected,$input,$policy);
                                    $data = Playground::request($mybb,$view);
                                }
                            } elseif ($action === 'preview.document' || $action === 'preview.tokens') {
                                $store = new \ATF\Infrastructure\FamilyStore($db);
                                $view = null;
                                if ($action === 'preview.tokens') {
                                    $raw = $mybb->get_input('patch');
                                    if (strlen($raw) > 65536) throw new \DomainException('atf.config_limit');
                                    $view = $store->previewTokens($mybb->get_input('source'),$mybb->get_input('revision',\MyBB::INPUT_INT),
                                        $mybb->get_input('expectedVersion',\MyBB::INPUT_INT),json_decode($raw,true,8,JSON_THROW_ON_ERROR));
                                    require_once __DIR__.'/ForumPreview.php';
                                    require_once dirname(__DIR__).'/Tokens/Styles.php';
                                    $tokens = ForumPreview::tokens($view);
                                    $data = ['tokens'=>$tokens,'familyTokens'=>$view['tokens']['values'],'tokenCss'=>\ATF\Tokens\Styles::rules('body.atf-active',$tokens)];
                                } else {
                                    $id = $mybb->get_input('snapshot',\MyBB::INPUT_INT);
                                    if ($id > 0) {
                                        $p = TABLE_PREFIX.'af_atf_';
                                        $selection = $db->fetch_array($db->write_query("SELECT f.slug,r.revision_no,r.edit_version
                                            FROM {$p}family_revisions r JOIN {$p}families f ON f.id=r.family_id WHERE r.id={$id}"));
                                        if (!$selection) throw new \DomainException('atf.unavailable_parent');
                                        $view = $store->inspect($selection['slug'],(int)$selection['revision_no'],(int)$selection['edit_version']);
                                    }
                                    require_once __DIR__.'/Playground.php';
                                    $data = Playground::request($mybb,$view);
                                }
                            } elseif ($action === 'recipes.preview') {
                                require_once __DIR__.'/RecipeEditor.php';
                                require_once dirname(__DIR__).'/Runtime/VisualAssets.php';
                                require_once dirname(__DIR__).'/Tokens/Styles.php';
                                $data = RecipeEditor::preview($db, $mybb);
                            } elseif ($action === 'draft.history') {
                                $original = $mybb->get_input('originalAction');
                                $direction = $mybb->get_input('direction');
                                $reference = $mybb->get_input('reference');
                                $config = $mybb->get_input('checkpoint');
                                if (!self::canReplay($original) || !in_array($direction, ['undo','redo'], true)
                                    || !preg_match('/^[a-f0-9]{24}$/D', $reference) || strlen($config) > 262144) {
                                    throw new \DomainException('atf.invalid_checkpoint');
                                }
                                $data = (new \ATF\Infrastructure\FamilyStore($db))->save($action, '', '',
                                    $mybb->get_input('source'), $mybb->get_input('revision', \MyBB::INPUT_INT),
                                    $mybb->get_input('expectedVersion', \MyBB::INPUT_INT), (int)$mybb->user['uid'],
                                    $diagnostic, '', '', ['action'=>$original,'direction'=>$direction,
                                        'reference'=>$reference,'config'=>$config]);
                            } elseif ($action === 'backup.create' || $action === 'backup.restore') {
                                require_once dirname(__DIR__).'/Packages/Backup.php';
                                $actor = (int)$mybb->user['uid'];
                                if ($action === 'backup.create') {
                                    $data = ['operationId'=>\ATF\Packages\Backup::enqueue($db, $actor)];
                                } else {
                                    $source = $mybb->get_input('source');
                                    $revision = $mybb->get_input('revision', \MyBB::INPUT_INT);
                                    $row = \ATF\Packages\Backup::draft($db, $mybb->get_input('digest'), $source, $revision);
                                    $data = (new \ATF\Infrastructure\FamilyStore($db))->save($action, '', '', $source,
                                        $revision, $mybb->get_input('expectedVersion', \MyBB::INPUT_INT), $actor, $diagnostic, '', '', $row);
                                }
                            } elseif (in_array($action, ['asset.cleanup','collection.create','collection.add','collection.rename','collection.remove','asset.create','asset.append','asset.retire','asset.copy','asset.tags'], true)) {
                                require_once __DIR__.'/AssetManager.php';
                                $data = AssetManager::save($db, $mybb);
                            } elseif (in_array($action,['portable.publisher','portable.library_plan','portable.library_apply','portable.backup_index','portable.backup_index_batch','portable.provider_apply','portable.export','portable.build_export','portable.upload','portable.compare','portable.install'],true)) {
                                require_once __DIR__.'/PackagePanel.php';
                                $data = PackagePanel::handle($db,$mybb,$action);
                            } elseif ($action === 'package.inspect' || $action === 'package.apply') {
                                require_once dirname(__DIR__).'/Packages/ThemePack.php';
                                $data = \ATF\Packages\ThemePack::inspect($_FILES['package'] ?? [], $db);
                                if ($action === 'package.apply') {
                                    if (!hash_equals($data['digest'], $mybb->get_input('digest'))) {
                                        throw new \DomainException('atf.package_stale');
                                    }
                                    $store = new \ATF\Infrastructure\FamilyStore($db);
                                    $source = $mybb->get_input('source');
                                    $revision = $mybb->get_input('revision', \MyBB::INPUT_INT);
                                    $expected = $mybb->get_input('expectedVersion', \MyBB::INPUT_INT);
                                    if (isset($data['family'])) {
                                        if (!self::allowed('create') || !self::allowed('assets')) throw new \DomainException('atf.import_denied');
                                        $data = $store->save('package.family', $mybb->get_input('slug'), $data['manifest']['name'],
                                            '', 0, 0, (int)$mybb->user['uid'], $diagnostic, '', '', $data);
                                    } else {
                                        if ($source === '' || $revision < 1) throw new \DomainException('atf.package_select_draft');
                                        $data = $store->save('package.apply', '', '', $source,
                                            $revision, $expected, (int)$mybb->user['uid'], $diagnostic, '', '', $data);
                                    }
                                }
                            } elseif ($action === 'package.palette') {
                                require_once dirname(__DIR__).'/Packages/ThemePack.php';
                                $data = \ATF\Packages\ThemePack::export(new \ATF\Infrastructure\FamilyStore($db), $mybb, $db);
                            } elseif ($action === 'script.grant' || $action === 'script.revoke') {
                                require_once __DIR__.'/ScriptTrust.php';
                                $data = ScriptTrust::decide($db, $mybb, $action === 'script.grant');
                            } elseif ($action === 'migration.rollback') {
                                if ($mybb->get_input('confirmRestore') !== '1') throw new \DomainException('atf.migration_input');
                                require_once dirname(__DIR__).'/Migration/ConfigurationRollback.php';
                                $data = \ATF\Migration\ConfigurationRollback::restore($db, $mybb->get_input('sourceDigest'),
                                    $mybb->get_input('expectedDigest'));
                            } elseif (str_starts_with($action, 'migration.')) {
                                require_once dirname(__DIR__).'/Migration/Journal.php';
                                $data = \ATF\Migration\Journal::advance($db, $action, $mybb->get_input('sourceDigest'),
                                    (int)$mybb->user['uid']);
                            } elseif ($action === 'build.publish' || $action === 'build.rollback') {
                                require_once dirname(__DIR__).'/Build/Publication.php';
                                $version = $mybb->get_input('expectedGeneration');
                                if (!ctype_digit($version)) throw new \DomainException('atf.pointer_version');
                                $data = (new \ATF\Build\Publication($db))->switchBuild(
                                    $action === 'build.rollback', $mybb->get_input('operationId', \MyBB::INPUT_INT),
                                    $mybb->get_input('buildHash'), (int)$version, (int)$mybb->user['uid']);
                            } elseif ($action === 'build.cancel') {
                                require_once dirname(__DIR__).'/Infrastructure/Operations.php';
                                $data = ['cancelled'=>(new \ATF\Infrastructure\Operations($db))->cancel(
                                    $mybb->get_input('operationId', \MyBB::INPUT_INT), (int)$mybb->user['uid'],
                                    $mybb->get_input('operationKind') === 'compile_preview' ? 'compile_preview' : 'compile_snapshot')];
                            } elseif ($action === 'build.accept') {
                                if ($mybb->get_input('confirmed') !== '1') throw new \DomainException('atf.accept_confirmation');
                                require_once dirname(__DIR__).'/Build/Acceptance.php';
                                $data = (new \ATF\Build\Acceptance($db))->record(
                                    $mybb->get_input('operationId', \MyBB::INPUT_INT),
                                    $mybb->get_input('buildHash'), (int)$mybb->user['uid']);
                            } elseif ($action === 'build.system_preview') {
                                require_once dirname(__DIR__).'/Build/BuildJob.php';
                                $data = (new \ATF\Build\BuildJob($db))->previewSystem(
                                    $mybb->get_input('snapshot', \MyBB::INPUT_INT), (int)$mybb->user['uid']);
                            } elseif ($action === 'build.system') {
                                require_once dirname(__DIR__).'/Build/BuildJob.php';
                                $data = (new \ATF\Build\BuildJob($db))->freezeSystem($mybb->get_input('source'),
                                    $mybb->get_input('revision', \MyBB::INPUT_INT), [
                                        'palette'=>$mybb->get_input('paletteRevision', \MyBB::INPUT_INT),
                                        'background'=>$mybb->get_input('backgroundRevision', \MyBB::INPUT_INT),
                                        'header'=>$mybb->get_input('headerRevision', \MyBB::INPUT_INT),
                                    ], (int)$mybb->user['uid']);
                            } elseif ($action === 'build.checkpoint') {
                                require_once dirname(__DIR__).'/Build/BuildJob.php';
                                $data = (new \ATF\Build\BuildJob($db))->freezeDraft($mybb->get_input('source'),
                                    $mybb->get_input('revision',\MyBB::INPUT_INT),$mybb->get_input('expectedVersion',\MyBB::INPUT_INT),
                                    (int)$mybb->user['uid'],false);
                            } elseif ($action === 'build.compile') {
                                require_once dirname(__DIR__).'/Build/BuildJob.php';
                                $data = (new \ATF\Build\BuildJob($db))->freezeDraft(
                                    $mybb->get_input('source'), $mybb->get_input('revision', \MyBB::INPUT_INT),
                                    $mybb->get_input('expectedVersion', \MyBB::INPUT_INT), (int)$mybb->user['uid']);
                            } elseif ($action === 'compatibility.prepare') {
                                require_once dirname(__DIR__).'/Assets/Catalog.php';
                                $data = (new \ATF\Assets\Catalog($db))->prepareCompatibility(
                                    $mybb->get_input('familyId', \MyBB::INPUT_INT),
                                    $mybb->get_input('revisionId', \MyBB::INPUT_INT), (int)$mybb->user['uid']);
                            } elseif ($action === 'compatibility.review') {
                                require_once dirname(__DIR__).'/Assets/Catalog.php';
                                $patch = $mybb->get_input('palettePatch') ?: null;
                                if ($mybb->get_input('structuredPatch') === '1') {
                                    $input = $mybb->get_input('paletteColors', \MyBB::INPUT_ARRAY);
                                    $colors = [];
                                    foreach ($input as $key=>$value) {
                                        if (!is_string($value) || ($value !== '' && !preg_match('/^#[0-9a-f]{6}$/iD', $value))) {
                                            throw new \DomainException('atf.palette_patch');
                                        }
                                        if ($value !== '') $colors[$key] = strtolower($value);
                                    }
                                    $patch = json_encode((object)$colors, JSON_THROW_ON_ERROR);
                                }
                                $data = (new \ATF\Assets\Catalog($db))->review(
                                    $mybb->get_input('familyId', \MyBB::INPUT_INT),
                                    $mybb->get_input('revisionId', \MyBB::INPUT_INT),
                                    $mybb->get_input('expectedVersion', \MyBB::INPUT_INT),
                                    $mybb->get_input('artistic'), $mybb->get_input('reason'),
                                    (int)$mybb->user['uid'], $diagnostic,
                                    $patch);
                            } elseif ($action === 'media.admit') {
                                require_once dirname(__DIR__).'/Assets/Catalog.php';
                                $input = $mybb->get_input('passport');
                                if (strlen($input) > 262144) throw new \DomainException('atf.passport_limit');
                                $passport = json_decode($input, true, 32, JSON_THROW_ON_ERROR);
                                if (!is_array($passport)) throw new \DomainException('atf.passport');
                                $revision = (new \ATF\Assets\Catalog($db))->admitMedia(
                                    $mybb->get_input('resourceId', \MyBB::INPUT_INT),
                                    $mybb->get_input('expectedVersion', \MyBB::INPUT_INT),
                                    $mybb->get_input('mediaId', \MyBB::INPUT_INT),
                                    (int)$mybb->user['uid'], $passport);
                                $data = ['revisionId' => $revision, 'status' => 'validated'];
                            } elseif (in_array($action, ['media.submit', 'media.reprocess_svg'], true)) {
                                require_once dirname(__DIR__).'/Assets/Media.php';
                                $media = \ATF\Assets\Media::configured($db);
                                $data = $action === 'media.submit'
                                    ? $media->submit($_FILES['media'] ?? [])
                                    : $media->reprocessSvg($mybb->get_input('mediaId', \MyBB::INPUT_INT));
                            } elseif ($action === 'media.source') {
                                require_once dirname(__DIR__).'/Assets/Media.php';
                                $data = \ATF\Assets\Media::configured($db)->submitSvgSource($mybb->get_input('svgSource'));
                            } elseif ($action === 'preview.css') {
                                require_once __DIR__.'/Expert.php';
                                require_once __DIR__.'/Playground.php';
                                $view = (new \ATF\Infrastructure\FamilyStore($db))->previewCss($mybb->get_input('source'),
                                    $mybb->get_input('revision', \MyBB::INPUT_INT), $mybb->get_input('expectedVersion', \MyBB::INPUT_INT),
                                    Expert::cssInput($mybb));
                                $data = Playground::request($mybb,$view);
                            } elseif ($action === 'families.schema' || $action === 'preview.schema') {
                                $raw = $mybb->get_input('familyConfig');
                                if (strlen($raw) > 524288) throw new \DomainException('atf.config_limit');
                                $config = json_decode($raw,false,64,JSON_THROW_ON_ERROR);
                                if (!$config instanceof \stdClass) throw new \DomainException('atf.invalid_config');
                                $store = new \ATF\Infrastructure\FamilyStore($db);
                                $source = $mybb->get_input('source');
                                $revision = $mybb->get_input('revision', \MyBB::INPUT_INT);
                                $expected = $mybb->get_input('expectedVersion', \MyBB::INPUT_INT);
                                if ($action === 'families.schema') {
                                    $data = $store->save($action,'','',$source,$revision,$expected,(int)$mybb->user['uid'],
                                        $diagnostic,'','',['config'=>$config]);
                                } else {
                                    require_once __DIR__.'/Playground.php';
                                    $data = Playground::request($mybb,$store->previewSchema($source,$revision,$expected,$config));
                                }
                            } elseif ($action === 'families.javascript') {
                                $data = (new \ATF\Infrastructure\FamilyStore($db))->save($action, '', '',
                                    $mybb->get_input('source'), $mybb->get_input('revision', \MyBB::INPUT_INT),
                                    $mybb->get_input('expectedVersion', \MyBB::INPUT_INT), (int)$mybb->user['uid'],
                                    $diagnostic, '', '', ['ids'=>$mybb->get_input('scriptId', \MyBB::INPUT_ARRAY),
                                        'sources'=>$mybb->get_input('scriptSource', \MyBB::INPUT_ARRAY)]);
                            } elseif ($action === 'families.css') {
                                require_once __DIR__.'/Expert.php';
                                $data = (new \ATF\Infrastructure\FamilyStore($db))->save($action, '', '',
                                    $mybb->get_input('source'), $mybb->get_input('revision', \MyBB::INPUT_INT),
                                    $mybb->get_input('expectedVersion', \MyBB::INPUT_INT), (int)$mybb->user['uid'],
                                    $diagnostic, '', '', ['modules'=>Expert::cssInput($mybb)]);
                            } elseif ($action === 'families.template' || $action === 'preview.template') {
                                $slots = $mybb->get_input('slotOrder', \MyBB::INPUT_ARRAY);
                                if (count($slots) > 32) throw new \DomainException('atf.template_size');
                                $store = new \ATF\Infrastructure\FamilyStore($db);
                                $input = ['component'=>$mybb->get_input('component'),'slots'=>$slots];
                                $decoration = trim($mybb->get_input('decoration'));
                                if ($decoration !== '') {
                                    if (strlen($decoration) > 8192) throw new \DomainException('atf.decor_size');
                                    $tree = json_decode($decoration, false, 16);
                                    if (json_last_error() !== JSON_ERROR_NONE || !$tree instanceof \stdClass) {
                                        throw new \DomainException('atf.decor_schema');
                                    }
                                    $input['decoration'] = $tree;
                                }
                                $source = $mybb->get_input('source');
                                $revision = $mybb->get_input('revision', \MyBB::INPUT_INT);
                                $expected = $mybb->get_input('expectedVersion', \MyBB::INPUT_INT);
                                if ($action === 'families.template') {
                                    $data = $store->save($action,'','',$source,$revision,$expected,(int)$mybb->user['uid'],
                                        $diagnostic,'','',$input);
                                } else {
                                    require_once __DIR__.'/Playground.php';
                                    $data = Playground::request($mybb,$store->previewTemplate($source,$revision,$expected,$input));
                                }
                            } elseif (in_array($action, ['families.clone','families.inherit'], true)
                                && $mybb->get_input('creationSource') !== '') {
                                $raw = $mybb->get_input('creationSource');
                                if (!preg_match('/^([1-9][0-9]{0,17}):([1-9][0-9]{0,9})$/D', $raw, $match)) {
                                    throw new \DomainException('atf.unavailable_parent');
                                }
                                $id = (int)$match[1];
                                $p = TABLE_PREFIX.'af_atf_';
                                $query = $db->write_query("SELECT f.slug,r.revision_no FROM {$p}family_revisions r
                                    JOIN {$p}families f ON f.id=r.family_id WHERE r.id={$id}", true);
                                $parent = $query ? $db->fetch_array($query) : null;
                                if (!$parent) throw new \DomainException('atf.unavailable_parent');
                                $data = (new \ATF\Infrastructure\FamilyStore($db))->save($action, $mybb->get_input('slug'),
                                    $mybb->get_input('name'), $parent['slug'], (int)$parent['revision_no'], (int)$match[2],
                                    (int)$mybb->user['uid'], $diagnostic, '', '', self::creationInput($mybb));
                            } elseif ($action === 'families.restore') {
                                $data = (new \ATF\Infrastructure\FamilyStore($db))->save($action, '', '',
                                    $mybb->get_input('source'), $mybb->get_input('revision', \MyBB::INPUT_INT),
                                    $mybb->get_input('expectedVersion', \MyBB::INPUT_INT), (int)$mybb->user['uid'],
                                    $diagnostic, '', '', ['revision'=>$mybb->get_input('restoreRevision', \MyBB::INPUT_INT)]);
                            } elseif ($action === 'families.recipe') {
                                require_once __DIR__.'/RecipeEditor.php';
                                $data = (new \ATF\Infrastructure\FamilyStore($db))->save($action, '', '',
                                    $mybb->get_input('source'), $mybb->get_input('revision', \MyBB::INPUT_INT),
                                    $mybb->get_input('expectedVersion', \MyBB::INPUT_INT), (int)$mybb->user['uid'],
                                    $diagnostic, '', '', RecipeEditor::input($mybb));
                            } else {
                                $data = (new \ATF\Infrastructure\FamilyStore($db))->save(
                                    $action, $mybb->get_input('slug'), $mybb->get_input('name'),
                                    $mybb->get_input('source'), $mybb->get_input('revision', \MyBB::INPUT_INT),
                                    $mybb->get_input('expectedVersion', \MyBB::INPUT_INT), (int)$mybb->user['uid'], $diagnostic,
                                    $mybb->get_input('role'), $mybb->get_input('fontId'),
                                    $action === 'families.layout' ? [
                                        'component'=>$mybb->get_input('component'), 'width'=>$mybb->get_input('width'),
                                        'variant'=>$mybb->get_input('variant'), 'state'=>$mybb->get_input('state'),
                                        'mode'=>$mybb->get_input('mode'), 'gap'=>$mybb->get_input('gap', \MyBB::INPUT_INT),
                                        'columns'=>$mybb->get_input('columns', \MyBB::INPUT_INT),
                                    ] : ($action === 'families.defaults' ? [
                                        'palette' => $mybb->get_input('paletteRevision', \MyBB::INPUT_INT),
                                        'background' => $mybb->get_input('backgroundRevision', \MyBB::INPUT_INT),
                                        'header' => $mybb->get_input('headerRevision', \MyBB::INPUT_INT),
                                    ] : ($action === 'families.edit'
                                        ? json_decode($mybb->get_input('patch'), true, 8, JSON_THROW_ON_ERROR)
                                        : ($action === 'families.create' ? self::creationInput($mybb) : []))));

                            }
                            if (!self::allowed('preview')) unset($data['tokenCss']);
                            if ($mybb->get_input('workspace') !== '1') unset($data['checkpoint']);
                            $status = ($data['cancelled'] ?? true) === false ? 409 : 200;
                        } catch (\DomainException $error) {
                            if (preg_match('/^atf\.[a-z0-9_]{1,64}$/D', $error->getMessage())) $data = ['reason'=>$error->getMessage()];
                            if ($error instanceof \ATF\Tokens\TokenException) {
                                $data['tokens'] = $error->tokens;
                                $key = 'atf_studio_workspace_'.substr($error->getMessage(),4);
                                $data['message'] = $lang->$key ?? $error->getMessage();
                            }
                            if (str_starts_with($error->getMessage(), 'atf.css_') || str_starts_with($error->getMessage(), 'atf.script_')
                                || $error->getMessage() === 'atf.schema_scope') {
                                require_once __DIR__.'/StudioText.php';
                                $data['message'] = StudioText::raw(substr($error->getMessage(),4));
                                $source = $error->getPrevious();
                                if ($source instanceof \Sabberworm\CSS\Parsing\SourceException && $source->getLineNumber()) {
                                    $data['location'] = StudioText::raw('expert_line').' '.$source->getLineNumber();
                                }
                            }
                            if (str_starts_with($error->getMessage(), 'atf.frame_')) {
                                require_once dirname(__DIR__).'/Frames/Renderer.php';
                                $data['message'] = \ATF\Frames\Renderer::diagnostic($error->getMessage());
                            }
                            $status = (str_starts_with($error->getMessage(), 'atf.queue_')
                                || str_starts_with($error->getMessage(), 'atf.worker_')
                                || str_starts_with($error->getMessage(), 'atf.storage_')) ? 503 : match ($error->getMessage()) {
                                'atf.immutable_or_stale', 'atf.slug_taken', 'atf.migration_stale',
                                'atf.resource_conflict', 'atf.palette_merge_conflict', 'atf.pointer_conflict', 'atf.publication_stale', 'atf.build_inputs_changed' => 409,
                                'atf.unavailable_parent' => 404,
                                'atf.catalog_disabled', 'atf.media_disabled', 'atf.storage_disabled' => 503,
                                default => 422,
                            };
                        } catch (\JsonException | \TypeError $error) {
                            $status = 422;
                            $data = ['reason'=>'atf.invalid_payload'];
                        } catch (\Throwable $error) {
                            $status = 503;
                            error_log('[ATF] '.$diagnostic.' '.$action.' '.$error::class);
                        }
                    }
                }
            }
        }
        if (!in_array($action,['recipes.preview','preview.document','preview.tokens','preview.visual','preview.policy','preview.css','preview.schema','preview.template'],true) && $permission !== null && ($status !== 200 || !in_array($action, [
            'families.create','families.clone','families.inherit','families.rename','families.edit','families.layout',
            'families.recipe','families.visual','families.policy','families.defaults','families.template','families.css','families.javascript','families.schema','fonts.assign','fonts.reset','backup.restore',
            'package.apply','compatibility.review','families.restore','draft.history',
        ], true))) {
            require_once dirname(__DIR__).'/Infrastructure/Audit.php';
            $target = (int)($data['id'] ?? $data['familyId'] ?? $data['resourceId'] ?? $data['operationId'] ?? $data['mediaId'] ?? $data['collectionId'] ?? 0);
            foreach (['operationId','resourceId','mediaId','familyId','collectionId'] as $key) {
                if ($target === 0) $target = $mybb->get_input($key, \MyBB::INPUT_INT);
            }
            \ATF\Infrastructure\Audit::record($db, (int)$mybb->user['uid'], $action, $target,
                (int)($data['revisionId'] ?? $data['revision'] ?? $data['snapshotId'] ?? ($mybb->get_input('revisionId', \MyBB::INPUT_INT) ?: $mybb->get_input('revision', \MyBB::INPUT_INT))),
                match ($status) {200=>'saved',403=>'denied',409=>'conflict',default=>'failed'}, $diagnostic);
        }
        return ['ok' => $status === 200, 'code' => $status, 'data' => $data,
            'diagnosticId' => $diagnostic];
    }
}
