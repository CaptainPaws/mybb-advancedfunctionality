<?php
declare(strict_types=1);

// Run from the checkout with PHP CLI, DOM and mbstring.
if (PHP_SAPI !== 'cli') exit(1);

define('IN_MYBB', 1);
define('IN_ADMINCP', 1);
define('MYBB_ROOT', dirname(__DIR__).'/');
define('AF_ADDONS', MYBB_ROOT.'inc/plugins/advancedfunctionality/addons/');
define('TABLE_PREFIX', 'test_');

function verify(bool $result, string $message): void
{
    if (!$result) throw new RuntimeException($message);
}

function af_is_addon_enabled(string $name): bool
{
    return in_array($name, ['adaptivethemeframework','advancedmenu'], true);
}

function af_get_addon_bootstrap_path(string $id): string
{
    return AF_ADDONS.$id.'/'.$id.'.php';
}

function htmlspecialchars_uni(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function my_number_format(int $value): string
{
    return number_format($value);
}

function check_admin_permissions(array $permission, bool $die): bool
{
    return true;
}

function advancedfunctionality_admin_permissions(): array
{
    return ['permissions'=>['index'=>1,'atf_studio_view'=>1,'atf_studio_preview'=>1] + ($GLOBALS['studioModePermissions'] ?? [])];
}

function verify_post_check(string $key, bool $silent): bool
{
    return $key === 'fixture-post-key';
}

function af_sync_addon_languages(array $manifest): void {}
function af_load_addon_lang(string $addon, bool $admin, string $language): void {}

final class MyBB
{
    public const INPUT_INT = 1;
    public array $usergroup = ['cancp'=>1];
    public array $settings = ['bburl'=>'https://forum.example.test'];
    public array $user = ['uid'=>1];
    public string $post_code = 'fixture-post-key';
    public string $request_method = 'post';
    public array $input = ['studio_action'=>'preview.document','my_post_key'=>'fixture-post-key','atf_response'=>'base64'];

    public function get_input(string $key, int $type = 0): string|int
    {
        return $type === self::INPUT_INT ? (int)($this->input[$key] ?? 0) : (string)($this->input[$key] ?? '');
    }
}

final class StudioSchemaFixture
{
    public function table_exists(string $name): bool
    {
        return false;
    }

    public function escape_string(string $value): string
    {
        return addslashes($value);
    }

    public function write_query(string $sql, bool $silent): ArrayIterator
    {
        verify(str_contains($sql, 'information_schema.TABLES'), 'Unexpected fixture database operation');
        $rows = [];
        $tables = new ReflectionMethod(\ATF\Infrastructure\StudioSchema::class, 'tables');
        foreach ($tables->invoke(null) as $table=>$definition) {
            preg_match_all('/(?:^|,)\s*([a-z0-9_]+)\s+(BIGINT|INT|TINYINT|CHAR|VARCHAR|JSON)\b/', $definition, $columns, PREG_SET_ORDER);
            foreach ($columns as [, $column, $kind]) {
                $rows[] = ['tbl'=>TABLE_PREFIX.$table,'engine'=>'InnoDB','col'=>$column,'kind'=>$kind];
            }
        }
        return new ArrayIterator($rows);
    }

    public function fetch_array(ArrayIterator $rows): array|false
    {
        $value = $rows->current();
        $rows->next();
        return $value ?? false;
    }
}

$mybb = new MyBB;
$db = new StudioSchemaFixture;
$atf = AF_ADDONS.'adaptivethemeframework/';
require $atf.'adaptivethemeframework.php';
require $atf.'admin.php';
require $atf.'src/Application/StudioV1.php';
require $atf.'src/Application/Playground.php';
$lang = (object)(require $atf.'manifest.php')['lang']['russian']['admin'];
$lang->language = 'russian';

if (($argv[1] ?? '') === 'transport') {
    $_SERVER['HTTP_ACCEPT'] = 'application/vnd.atf.studio+base64';
    AF_Admin_Adaptivethemeframework::studioResponse();
}

use ATF\Application\ForumPreview;
use ATF\Application\Playground;
use ATF\Application\StudioV1;
use ATF\Assets\Compatibility;
use ATF\Components\Layout;
use ATF\Components\VisualContract;

if (($argv[1] ?? '') === 'trusted-authoring') {
    define('ATF_STUDIO_FLAGS', ['expert_mode_enabled'=>false,'trusted_authoring_enabled'=>true,'package_import_enabled'=>false]);
    $mybb->settings['af_atf_studio_import'] = '1';
    verify(!StudioV1::enabled('package_import_enabled'), 'ACP setting overrode an explicit deployment import shutdown');
    $GLOBALS['studioModePermissions'] = ['atf_studio_edit'=>1,'atf_studio_css'=>1,'atf_studio_templates'=>1];
    verify(!StudioV1::allowed('javascript'), 'Trusted source authoring cannot use safe Expert permissions');
    $GLOBALS['studioModePermissions']['atf_studio_javascript'] = 1;
    verify(StudioV1::allowed('javascript') && StudioV1::allowed('edit'), 'Trusted source authoring uses its own opt-in and grant');
    verify(!StudioV1::allowed('css') && !StudioV1::allowed('templates'), 'Safe Expert flag is independent of Trusted JavaScript');
    require $atf.'src/Application/ScriptTrust.php';
    verify(!\ATF\Application\ScriptTrust::previewStatus()['available'], 'Authoring cannot grant isolated execution');
    echo "ATF COMPLETE-13 trusted authoring permissions passed\n";
    exit;
}

$GLOBALS['studioModePermissions'] = ['atf_studio_css'=>1,'atf_studio_templates'=>1,'atf_studio_javascript'=>1];
verify(StudioV1::allowed('css') && StudioV1::allowed('templates'), 'Safe Expert is available with the matching grants and default deployment flags');
verify(StudioV1::allowed('javascript') && !StudioV1::enabled('trusted_js_enabled'),
    'Authorized authoring is available independently of the public execution switch');
verify(!StudioV1::enabled('package_import_enabled'), 'Package import must start disabled');
$mybb->settings['af_atf_studio_import'] = '1';
verify(StudioV1::enabled('package_import_enabled') && !StudioV1::allowed('import'), 'Enabling import must preserve ACP grants');
unset($mybb->settings['af_atf_studio_import']);
unset($GLOBALS['studioModePermissions']);

verify(!isset(VisualContract::catalog()[VisualContract::MENU_RAIL]), 'Fixture must start before AdvancedMenu loads');
VisualContract::loadStudioOwners();
$registered = VisualContract::catalog();
verify(isset($registered[VisualContract::MENU_RAIL]), 'ACP must register enabled native owners');
VisualContract::loadStudioOwners();
verify(VisualContract::catalog() === $registered, 'Repeated bootstrap changed the registry');

ob_start();
Playground::render($mybb, 1, null);
$html = ob_get_clean();
verify(str_contains($html, 'srcdoc=') && str_contains($html, 'atf-forum-card'), 'Initial ACP render missed forum cards');

$command = escapeshellarg(PHP_BINARY). ' '.escapeshellarg(__FILE__).' transport';
if (getenv('ATF_TEST_PHP')) $command = escapeshellarg(getenv('ATF_TEST_PHP')).' '.escapeshellarg(__FILE__).' transport';
$transport = shell_exec($command);
verify(is_string($transport) && $transport !== '', 'Missing Base64 transport');
$envelope = json_decode(base64_decode($transport, true) ?: '', true, 64, JSON_THROW_ON_ERROR);
verify($envelope['ok'] && str_contains($envelope['data']['document'], 'Путевые заметки'), 'Transport must return the UTF-8 document');
verify(preg_match('/^[a-f0-9]{24}$/D', $envelope['diagnosticId']) === 1, 'Missing diagnostic ID');

$GLOBALS['af_adaptivethemeframework_components'] = array_filter(
    $GLOBALS['af_adaptivethemeframework_components'], static fn(array $entry): bool => isset($entry['native_source'])
);
verify(StudioV1::dispatch()['ok'], 'The index must work with no component demos');
$mybb->input['scenario'] = 'component';
verify(StudioV1::dispatch()['code'] === 422, 'Unavailable Playground must fail explicitly');
$mybb->input['scenario'] = 'inventory';
verify(!ForumPreview::active('inventory') && StudioV1::dispatch()['code'] === 422, 'Disabled owner must remain unavailable');
$mybb->input['scenario'] = 'thread';
$thread = StudioV1::dispatch();
verify($thread['ok'] && str_contains($thread['data']['document'], 'data-atf-component="atf.postbit.composition"'), 'Postbit missing from preview');
$postbit = $registered['atf.postbit.composition']['contract'];
verify($postbit['criticality'] === 'presentation' && $postbit['slots']['actions']['protected'], 'Postbit outer edit boundary changed');
$config = (object)['id'=>'fixture','components'=>(object)['atf.postbit.composition'=>(object)[
    'visual'=>(object)['base:default:default:default:'=>(object)['padding'=>18,'surface'=>'#234567']],
]]];
verify(str_contains(Layout::styles($config,$registered), 'padding:18px;background-color:#234567;'), 'Postbit design rule did not compile');
$mybb->input['my_post_key'] = '';
verify(StudioV1::dispatch()['code'] === 403, 'Studio accepted a preview request without CSRF');

require_once $atf.'src/Assets/Compatibility.php';
$matrix = [];
foreach ([10=>'palette',20=>'background',30=>'header'] as $id=>$role) {
    $matrix[$id] = ['familyId'=>1,'role'=>$role,'technical'=>true,'artistic'=>'compatible','selectable'=>true];
}
$preference = ['palette'=>11];
$fallback = Compatibility::resolve(1,$matrix,['palette'=>10,'background'=>20,'header'=>30],$preference);
verify($fallback['saved'] === $preference && $fallback['effective']['palette'] === 10, 'Fallback lost the saved preference');
require_once $atf.'src/Runtime/Appearance.php';
foreach ($matrix as $id => &$item) $item['portableId'] = 'test-resource-'.$id;
unset($item);
$families = ['gothic'=>['id'=>1,'matrix'=>$matrix,'defaults'=>['palette'=>10,'background'=>20,'header'=>30],
    'allowNoBackground'=>true]];
$choice = ['selected'=>'gothic','families'=>['gothic'=>['resources'=>['background'=>'none']]]];
$withoutImage = \ATF\Runtime\Appearance::resolve($families,'gothic',$choice,[],false);
verify(array_key_exists('background',$withoutImage['effective']) && $withoutImage['effective']['background'] === null,
    'The explicit no-image choice was lost');
$inheritedImage = \ATF\Runtime\Appearance::resolve($families,'gothic',[],[],false);
verify($inheritedImage['effective']['background'] === 20, 'The family background should remain the inherited default');
$families['gothic']['allowNoBackground'] = false;
$forbiddenImage = \ATF\Runtime\Appearance::resolve($families,'gothic',$choice,[],false);
verify($forbiddenImage['effective']['background'] === 20 && isset($forbiddenImage['fallbacks']['background']),
    'A no-image choice must respect the current background policy');

$resourceDraft = \ATF\Families\Family::create('resource-mode-draft','Resource mode draft');
$resourceDraft = \ATF\Families\Family::restore(1,1,1,true,$resourceDraft->json);
$paletteOnly = $resourceDraft->withResourceDefaults(['palette'=>10],1,patch: true);
verify($paletteOnly->config()->defaults->palette === 10 && !isset($paletteOnly->config()->defaults->background),
    'Selecting one ready resource must not require other roles');
$withBackground = $paletteOnly->withResourceDefaults(['background'=>20],2,patch: true);
$clearedPalette = $withBackground->withResourceDefaults(['palette'=>0],3,patch: true);
verify(!isset($clearedPalette->config()->defaults->palette) && $clearedPalette->config()->defaults->background === 20,
    'Resetting a preset must preserve neighboring resource assignments');

$mybb->input['my_post_key'] = 'fixture-post-key';
$mybb->input['scenario'] = 'forum-display';
$mybb->input['viewportWidth'] = 834;
$mybb->settings['af_atf_page_max_width'] = '1111';
$forum = StudioV1::dispatch();
verify($forum['ok'] && $forum['data']['width'] === 834, 'Forum viewport selection was lost');
$html = $forum['data']['document'];
verify(str_contains($html, '--atf-page-max-width:1111px') && str_contains($html, 'data-atf-page-settings="1"'),
    'Preview diverged from the site page geometry');
verify(str_contains($html, 'class="atf-ornate atf-preview-frame"') && !str_contains($html, 'class="atf-ornate atf-forum-card"'),
    'Decorative frame inherited the forum card grid');
$mybb->input['scenario'] = 'index-full';
verify(str_contains(StudioV1::dispatch()['data']['document'], 'af-advancedmenu-layout'), 'Preview navigation lost its layout scope');
verify(StudioV1::publicationBlockers() === ['publication_flag_storage'],
    'Database deployment reported publication readiness without a storage probe');
foreach (['russian','english'] as $locale) {
    $labels = (require $atf.'manifest.php')['lang'][$locale]['admin'];
    foreach (['zoom_out','zoom_in','zoom_scale','zoom_expand','effect_playing','media_preview_transparent'] as $key) {
        verify(!empty($labels['atf_studio_panel_'.$key]), 'Missing locale label '.$locale.' '.$key);
    }
}
require_once $atf.'src/Assets/SvgInspector.php';
$legacyOrnament = <<<'SVG'
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><title>Ornament</title>
<g transform="translate(5 6) scale(1.5)">PATHS</g></svg>
SVG;
$legacyOrnament = str_replace('PATHS', str_repeat('<path d="M0 0 L6 0 L3 5 Z" fill="#bd9b64"/>',64), $legacyOrnament);
$removed = [];
$prepared = \ATF\Assets\SvgInspector::prepare($legacyOrnament, $removed);
$ornament = \ATF\Assets\SvgInspector::inspect($prepared);
verify($removed === ['doctype'=>1,'title'=>1] && $ornament['paths'] === 64
    && str_contains($prepared, 'transform="translate(5 6) scale(1.5)"'),
    'Legacy SVG preparation must keep supported geometric transformations and discard the external declaration');

require_once $atf.'src/Expert/ScriptEffects.php';
$literalEffects = \ATF\Expert\ScriptEffects::parse(
    "ATFVisual.effect(\"atf.studio.card\", \"fade\", \"load\", 600);\nATFVisual.log(\"Preview ready\");",
    ['atf.studio.card'=>true]
);
verify($literalEffects === [['effect','atf.studio.card','fade','load',600],['log','Preview ready']],
    'Trusted Preview must project literal Visual API calls as inert data');
try {
    \ATF\Expert\ScriptEffects::parse('ATFVisual.effect("atf.studio.card", "fade", "load", duration);',
        ['atf.studio.card'=>true]);
    verify(false, 'A JavaScript expression cannot be part of the preview operation grammar');
} catch (DomainException $error) {
    verify($error->getMessage() === 'atf.script_preview_operation:1', 'A rejected operation must report its source line');
}

$frameGeometry = \ATF\Frames\Geometry::resources('gothic');
$corner = $frameGeometry['card-corner']['viewBox'];
$rail = $frameGeometry['card-edge']['viewBox'];
$cornerPiece = ['part'=>'card-corner','viewBox'=>$corner,'bounds'=>[308,0,12,12],
    'attach'=>['end','start'],'mode'=>'fixed','layer'=>'edge'];
$railPiece = ['part'=>'card-edge','viewBox'=>$rail,'bounds'=>[12,0,296,8],
    'attach'=>['fill','start'],'mode'=>'repeat-x','layer'=>'edge'];
$passport = ['version'=>2,'role'=>'forum','minSize'=>[160,64],'maxSize'=>[1440,300],
    'safeInsets'=>[12,12,12,12],'overflow'=>[0,0,0,0],'pieces'=>[$cornerPiece,$railPiece],
    'responsive'=>[390=>['pieces'=>[$cornerPiece]]]];
\ATF\Frames\Geometry::plans('forum','gothic',$passport,320,80);
$overhang = $passport;
$overhang['pieces'][0]['bounds'][1] = -6;
$overhang['responsive'][390]['pieces'][0]['bounds'][1] = -6;
$overhang['overflow'] = [6,0,0,0];
\ATF\Frames\Geometry::plans('forum','gothic',$overhang,320,80);
$overhang['overflow'] = [2,0,0,0];
try {
    \ATF\Frames\Geometry::plans('forum','gothic',$overhang,320,80);
    verify(false, 'The frame accepted overhang outside the declared budget');
} catch (\ATF\Frames\PieceOverflow $error) {
    verify($error->index === 0 && $error->part === 'card-corner' && $error->edges === ['top'=>4.0],
        'Frame overflow must identify the part, edge and excess');
}

$tracks = \ATF\Frames\Geometry::adaptive('forum','gothic',$passport,320,80,[]);
verify(count($tracks) === 2 && count($tracks[0]['plan']['pieces']) === 1, 'The compact frame interval lost its composition');
verify($tracks[1]['wide'][0][0] === 1428.0 && $tracks[1]['wide'][0][2] === 12.0,
    'The right corner scaled with the panel instead of keeping its size');
verify($tracks[1]['wide'][1][2] === 1416.0 && $tracks[1]['tall'][1][3] === 8.0,
    'The rail did not keep its cross-axis thickness');
verify((bool)preg_match('/<pattern[^>]+patternUnits="userSpaceOnUse"/',
    \ATF\Frames\Renderer::compose($tracks[1]['plan'],'<button>Open</button>')),
    'The rail failed to tile at its native scale');
foreach (['russian','english'] as $locale) {
    $labels = (require $atf.'manifest.php')['lang'][$locale]['admin'];
    foreach (['import','load','copy','custom_width','scene_mobile','rule_bounds'] as $label) {
        verify(!empty($labels['atf_studio_panel_builder_'.$label]), 'Missing Frame Builder label '.$locale.' '.$label);
    }
}
$brass = (object)\ATF\Components\Recipe::presets()['brass'];
$storedBrass = json_decode(json_encode($brass, JSON_THROW_ON_ERROR), true, 16, JSON_THROW_ON_ERROR);
$storedBrass = json_decode(json_encode($storedBrass, JSON_THROW_ON_ERROR), false, 16, JSON_THROW_ON_ERROR);
verify(\ATF\Components\Recipe::paint($storedBrass) === \ATF\Components\Recipe::paint($brass),
    'Empty material color maps must survive the catalog to family JSON conversion');
$brass->finish['fill'] = 'radial';
$brass->finish['stops'][0]['source'] = 'family:color.surface';
$brass->finish['stops'][1]['source'] = 'preset:color.accent';
$brass->finish['blend'] = 'multiply';
$brass->finish['textureX'] = 30;
$brass->finish['textureY'] = 70;
$brass->finish['outerShadow'] = 32;
\ATF\Components\Recipe::validate('aged-brass',$brass,(object)\ATF\Components\Recipe::defaults());
$finishCss = \ATF\Components\Recipe::appearance($brass,'?action=atf_studio_asset&file=test.png');
verify(str_contains($finishCss, 'radial-gradient') && str_contains($finishCss, '--atf-material-family-surface')
    && str_contains($finishCss, '--atf-color-accent'), 'Material lost the difference between family and active preset colors');
verify(str_contains($finishCss, '30% 70%') && str_contains($finishCss, ',multiply,') && str_contains($finishCss, 'box-shadow:'),
    'The validated texture, blend or shadow disappeared from the material');
try {
    $brass->finish['stops'][0]['source'] = 'preset:unsafe';
    \ATF\Components\Recipe::paint($brass);
    verify(false,'Material accepted a color outside the token contract');
} catch (DomainException $error) {
    verify($error->getMessage() === 'atf.material_surface','An invalid material must report a material validation error');
}
$parentData = \ATF\Families\Family::create('material-parent','Material parent')->config();
$parentData->materials->{'family.surface'} = (object)['resourceRevisionId'=>11,'texture'=>(object)['resourceRevisionId'=>12]];
$childData = \ATF\Families\Family::create('material-child','Material child')->config();
$childData->extends = (object)['family'=>'material-parent','revision'=>1];
$childData->materials->{'family.surface'} = (object)['resourceRevisionId'=>13];
$materialLineage = \ATF\Families\Inheritance::flatten([
    \ATF\Families\Family::restore(101,1,1,false,json_encode($parentData,JSON_THROW_ON_ERROR)),
    \ATF\Families\Family::restore(102,1,1,true,json_encode($childData,JSON_THROW_ON_ERROR)),
]);
verify($materialLineage->materials->{'family.surface'}->resourceRevisionId === 13
    && !isset($materialLineage->materials->{'family.surface'}->texture), 'A replacement material retained its parent texture');
$effectDefaults = \ATF\Components\Recipe::defaults();
foreach (\ATF\Families\VisualPolicy::EFFECTS as $type) {
    $effect = (object)(['type'=>$type,'trigger'=>$type === 'transition' ? 'state' : 'visible','state'=>'default'] + $effectDefaults);
    \ATF\Families\VisualPolicy::effect($effect,['default']);
}
try {
    \ATF\Families\VisualPolicy::effect((object)(['type'=>'twinkle','duration'=>200,'state'=>'default'] + $effectDefaults));
    verify(false,'Animation Studio accepted high-frequency twinkle');
} catch (DomainException $error) {
    verify($error->getMessage() === 'atf.effect_budget','Animation Studio returned the wrong validation result');
}
$parentData->animations->{'atf.managed'} = (object)['atf.index.forum-card'=>(object)(['type'=>'border'] + $effectDefaults)];
$childData->animations->{'atf.managed'} = (object)['atf.index.forum-card'=>(object)['disabled'=>true]];
$effectLineage = \ATF\Families\Inheritance::flatten([
    \ATF\Families\Family::restore(101,1,1,false,json_encode($parentData,JSON_THROW_ON_ERROR)),
    \ATF\Families\Family::restore(102,1,1,true,json_encode($childData,JSON_THROW_ON_ERROR)),
]);
verify(!isset(\ATF\Families\VisualPolicy::validate($effectLineage,$registered)['animations']),
    'An explicitly disabled inherited effect reached the managed projection');
$parentData->policies->personalAppearance->profile = (object)['mode'=>'personal','accent'=>'#abc123','motion'=>'minimal',
    'overrides'=>['background']];
$change = ['kind'=>'personal','target'=>'profile','values'=>['accent'=>'#123abc','overrides'=>[]],'reset'=>false];
\ATF\Families\VisualPolicy::apply($childData,$change);
$policyLineage = static fn() => \ATF\Families\Inheritance::flatten([
    \ATF\Families\Family::restore(101,1,1,false,json_encode($parentData,JSON_THROW_ON_ERROR)),
    \ATF\Families\Family::restore(102,1,1,true,json_encode($childData,JSON_THROW_ON_ERROR)),
]);
$policy = \ATF\Families\VisualPolicy::validate($policyLineage(),$registered)['personal']['profile'];
verify($policy->mode === 'personal' && $policy->motion === 'minimal' && $policy->accent === '#123abc' && $policy->overrides === [],
    'A partial policy replaced inherited values or merged an explicit empty permission list');
$change['reset'] = true;
\ATF\Families\VisualPolicy::apply($childData,$change);
$policy = \ATF\Families\VisualPolicy::validate($policyLineage(),$registered)['personal']['profile'];
verify($policy->accent === '#abc123' && $policy->overrides === ['background'], 'Policy reset did not restore the pinned parent');
$targets = ['category:1'=>['ancestors'=>[]],'forum:2'=>['ancestors'=>['category:1']]];
$rules = ['category:1'=>['accent'=>'#ffffff','frame'=>'card'],'forum:2'=>['accent'=>'#000000']];
verify(\ATF\Families\VisualPolicy::forumRule($rules,'forum:2',$targets) === ['accent'=>'#000000','frame'=>'card'],
    'A forum rule failed to combine its category frame and local accent');
verify(\ATF\Families\VisualPolicy::forumAttributes($rules,'forum:2',$targets) === ' data-atf-forum-accent="forum:2"',
    'The compiled forum scope lost the policy origin');
require_once $atf.'src/Contracts/RuntimeV1.php';
verify(\ATF\Contracts\RuntimeV1::motionLimit('minimal','full') === 'minimal'
    && \ATF\Contracts\RuntimeV1::motionLimit('full','moderate') === 'moderate', 'A policy raised a viewer’s motion limit');
foreach (['russian','english'] as $locale) {
    $labels = (require $atf.'manifest.php')['lang'][$locale]['admin'];
    foreach (['effective','inherited','source','compare','affects_theme','affects_forums'] as $key) {
        verify(!empty($labels['atf_studio_panel_policy_'.$key]), 'Missing policy label '.$locale.' '.$key);
    }
}
$styled = \ATF\Families\Family::create('forum-styled','Forum appearance')->config();
$styled->defaults->forumVisual = (object)[
    'category:7'=>(object)['background'=>(object)['resourceRevisionId'=>5],'accent'=>'#234567','padding'=>18],
    'forum:12'=>(object)['background'=>'none','font'=>'serif','titleSize'=>24,'animation'=>'none'],
];
$forumStyles = \ATF\Families\VisualPolicy::validate($styled,$registered);
$css = \ATF\Families\VisualPolicy::css($styled,$forumStyles);
verify(str_contains($css,'[data-atf-forum-padding="category:7"]{padding:18px}')
    && str_contains($css,'font-size:24px'), 'Forum appearance lost bounded local geometry');
$forumTree = ['category:7'=>['ancestors'=>[]],'forum:12'=>['ancestors'=>['category:7']]];
$rule = \ATF\Families\VisualPolicy::forumRule($forumStyles['forum'],'forum:12',$forumTree);
verify($rule['background'] === 'none' && $rule['padding'] === 18 && $rule['font'] === 'serif',
    'Explicit background suppression or per-property category inheritance was lost');
verify(\ATF\Families\VisualPolicy::resources($styled) === [5], 'A forum background was omitted from the build roots');
$styled->defaults->forumVisual->{'forum:12'}->padding = 41;
try {
    \ATF\Families\VisualPolicy::validate($styled,$registered);
    verify(false,'Forum geometry accepted an invalid bound');
} catch (DomainException $error) {
    verify($error->getMessage() === 'atf.policy_target','Out of bounds geometry returned an unrelated error');
}
require_once $atf.'src/Packages/PackageImport.php';
require_once $atf.'src/Build/Compiler.php';
require_once $atf.'src/Assets/Media.php';
$sourceHash = hash('sha256',$legacyOrnament);
$removed = $detail = [];
$stage = '';
$checked = \ATF\Assets\SvgInspector::derivative($legacyOrnament,$sourceHash,$removed,$detail,microtime(true)+5,$stage);
$bytes = $checked['markup'];
unset($checked['markup']);
$mediaHash = hash('sha256',$bytes);
$portable = json_decode(json_encode(['media'=>['source'=>$sourceHash,'sha256'=>$mediaHash,
    'bytes'=>strlen($bytes),'mime'=>'image/svg+xml','policy'=>\ATF\Assets\Media::SVG_POLICY,'geometry'=>$checked]],
    JSON_THROW_ON_ERROR), false, 32, JSON_THROW_ON_ERROR);
$blobs = ['blobs/'.$sourceHash.'.bin'=>$legacyOrnament,'blobs/'.$mediaHash.'.bin'=>$bytes];
$used = [];
$verifyMedia = new ReflectionMethod(\ATF\Packages\PackageImport::class,'media');
$verifyMedia->invokeArgs(null,[$portable,$blobs,&$used,4000000,microtime(true)+5]);
verify(count($used) === 2, 'Portable verification did not check both SVG blobs');
$portable->media->geometry->viewBox[2] = 101;
try {
    $verifyMedia->invokeArgs(null,[$portable,$blobs,&$used,4000000,microtime(true)+5]);
    verify(false,'Portable verification accepted a changed SVG viewBox');
} catch (DomainException $error) {
    verify($error->getMessage() === 'atf.svg_policy','Changed SVG viewBox returned an unrelated error');
}

$incoming = (object)['families'=>(object)['entry'=>(object)['config'=>$styled]]];
$plan = ['source'=>['category:7'=>'Old category','forum:12'=>'Old category / Old forum'],
    'destination'=>['category:40'=>'New category','forum:41'=>'New category / New forum']];
$original = json_encode($incoming);
foreach ([['forum:12'=>'forum:41'],['category:7'=>'forum:41','forum:12'=>'forum:41']] as $invalid) {
    try {
        \ATF\Packages\PackageImport::mapForums($incoming,$plan,$invalid);
        verify(false,'The import accepted an incomplete or mismatched forum mapping');
    } catch (DomainException $error) {
        verify($error->getMessage() === 'atf.package_forum_mapping' && json_encode($incoming) === $original,
            'Rejected mapping altered the imported config');
    }
}
\ATF\Packages\PackageImport::mapForums($incoming,$plan,['category:7'=>'category:40','forum:12'=>'forum:41']);
verify(array_keys((array)$styled->defaults->forumVisual) === ['category:40','forum:41'], 'Forum imports kept source installation IDs');
$skipped = json_decode($original,false,64,JSON_THROW_ON_ERROR);
\ATF\Packages\PackageImport::mapForums($skipped,$plan,['category:7'=>'skip','forum:12'=>'forum:41']);
verify(array_keys((array)$skipped->families->entry->config->defaults->forumVisual) === ['forum:41'],
    'Explicitly skipped category appearance survived the import');
foreach (['russian','english'] as $locale) {
    $labels = (require $atf.'manifest.php')['lang'][$locale]['admin'];
    verify(!empty($labels['atf_studio_panel_portable_family_history'])
        && !empty($labels['atf_studio_reason_package_forum_mapping']), 'Missing package labels for '.$locale);
}
// Preview may isolate a legacy component fault. The compiler still rejects it.
VisualContract::registerStudio();
$registered = VisualContract::catalog();
$old = \ATF\Families\Family::create('workspace-legacy','Legacy workspace')->config();
$base = 'base:default:default:default:';
$old->components->{'atf.studio.card'} = (object)['visual'=>(object)[$base=>(object)['order'=>'legacy-order-format']]];
$old->components->{VisualContract::TOPIC_CARD} = (object)['visual'=>(object)[$base=>(object)['padding'=>16]]];
$isolated = [];
Layout::styles($old,$registered,[],false,static function(string $component,Throwable $error) use (&$isolated): void {
    $isolated[$component] = $error::class;
});
verify(array_keys($isolated) === ['atf.studio.card'], 'Preview lost a healthy component or failed to isolate the invalid rule');
try {
    Layout::styles($old,$registered);
    verify(false,'A build accepted an invalid stored slot rule');
} catch (DomainException|TypeError|ValueError $error) {
    verify(isset($isolated['atf.studio.card']), 'Strict and Preview validation disagree');
}
$legacy = \ATF\Families\Family::restore(12,1,5,true,json_encode($old,JSON_THROW_ON_ERROR));
$updated = $legacy->visual(['component'=>VisualContract::TOPIC_CARD,'scope'=>['base','default','default','default',''],
    'reset'=>false,'properties'=>['padding'=>20]],5,static fn() => null);
verify($updated->config()->components->{'atf.studio.card'}->visual->$base->order === 'legacy-order-format',
    'Saving a healthy component removed another component’s stored data');
$restored = $updated->visual(['component'=>'atf.studio.card','resetComponent'=>true,'properties'=>[]],6,static fn() => null);
verify(!isset($restored->config()->components->{'atf.studio.card'}->visual)
    && $restored->config()->components->{VisualContract::TOPIC_CARD}->visual->$base->padding === 20,
    'Explicit restore changed unrelated component settings');
verify(Layout::normalizeSlots('atf.studio.card',['title','description','meta']) === ['title','description','meta','actions'],
    'A valid older card lost its implicit protected actions');
verify(!ForumPreview::active('application') && ForumPreview::active('editor') && ForumPreview::active('statistics'),
    'Preview did not respect the owner availability of native scenarios');
echo "ATF RECOVERY-07/08 and COMPLETE-12 regression checks passed\n";
