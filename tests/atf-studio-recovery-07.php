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
    return ['permissions'=>['index'=>1,'atf_studio_view'=>1,'atf_studio_preview'=>1]];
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
verify(StudioV1::publicationBlockers() === ['publication_flag_publication','publication_flag_storage','publication_flag_worker_explicit'],
    'D10 fixture reported public publication readiness');
foreach (['russian','english'] as $locale) {
    $labels = (require $atf.'manifest.php')['lang'][$locale]['admin'];
    foreach (['zoom_out','zoom_in','zoom_scale','zoom_expand','effect_playing','media_preview_transparent'] as $key) {
        verify(!empty($labels['atf_studio_panel_'.$key]), 'Missing locale label '.$locale.' '.$key);
    }
}
echo "ATF RECOVERY-07/08 regression checks passed\n";
