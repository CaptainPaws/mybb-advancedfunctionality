<?php

// Run with PHP CLI.
define('IN_MYBB', 1);
require dirname(__DIR__).'/inc/plugins/advancedfunctionality/post-sync.php';

function expect(bool $pass, string $label): void
{
    if (!$pass) {
        throw new RuntimeException($label);
    }
}

function get_thread(int $tid): ?array { return $GLOBALS['test_thread'][$tid] ?? null; }
function get_post(int $pid): ?array { return $GLOBALS['test_posts'][$pid] ?? null; }
function get_forum(int $fid): ?array { return $fid === 3 ? ['active' => 1, 'type' => 'f'] : null; }
function forum_permissions(int $fid): array { return $GLOBALS['test_permissions']; }
function forum_password_validated(array $forum, bool $ignoreEmpty, bool $parents): bool
{
    expect($ignoreEmpty && $parents, 'Must require the parent forum passwords.');
    return $GLOBALS['test_password'];
}

$mybb = (object)['settings' => [], 'user' => ['uid' => 9], 'usergroup' => ['canview' => 1]];
$test_thread = [4 => ['fid' => 3, 'uid' => 8, 'closed' => '0', 'visible' => 1]];
$test_posts = [5 => ['fid' => 3, 'tid' => 4, 'uid' => 8, 'visible' => 1]];
$test_permissions = ['canview' => 1, 'canviewthreads' => 1];
$test_password = true;

expect(af_post_sync_enabled(), 'Upgrade default is enabled.');
$mybb->settings['af_post_sync_enabled'] = '0';
expect(!af_post_sync_enabled(), 'Explicit off switch.');
unset($mybb->settings['af_post_sync_enabled']);
foreach ([null, [], '', '0', '01', '1e2', '4294967296', '12 ', 12] as $invalid) {
    expect(af_post_sync_id($invalid) === 0, 'Reject a noncanonical id.');
}
expect(af_post_sync_id('12') === 12, 'Accept canonical id.');
expect(af_post_sync_context(4, 5, 'reply')['uid'] === 8, 'Return the author, not the viewer.');
expect(af_post_sync_context(4, 6, 'reply') === null, 'Missing post.');
$test_posts[5]['tid'] = 7;
expect(af_post_sync_context(4, 5, 'reply') === null, 'Other thread.');
$test_posts[5]['tid'] = 4;
foreach ([-1, 0] as $visibility) {
    $test_posts[5]['visible'] = $visibility;
    expect(af_post_sync_context(4, 5, 'reply') === null, 'Hidden or deleted post.');
}
$test_posts[5]['visible'] = 1;
$test_password = false;
expect(af_post_sync_context(4, 5, 'reply') === null, 'Unvalidated forum password.');
$test_password = true;
$test_permissions['canonlyviewownthreads'] = 1;
expect(af_post_sync_context(4, 5, 'reply') === null, 'Own-thread ACL.');
$test_permissions['canonlyviewownthreads'] = 0;
$mybb->user['uid'] = 0;
expect(af_post_sync_context(4, 5, 'reply')['viewer'] === 0, 'Public guest scope.');
$mybb->settings['boardclosed'] = 1;
expect(af_post_sync_context(4, 5, 'reply') === null, 'Closed board.');

$definition = ['scope' => 'uid', 'operations' => ['reply'], 'read' => 'fixture_read', 'available' => 'fixture_check'];
$registry = af_post_sync_providers([
    ['id' => 'example', 'bootstrap' => 'trusted.php', 'post_sync' => [
        'native' => $definition,
        'component' => $definition + ['owner' => 'other', 'bootstrap' => 'wrong.php'],
        '../unknown' => $definition,
        'invalid' => array_replace($definition, ['scope' => 'global']),
    ]],
]);
expect(array_keys($registry) === ['native', 'component'], 'Reserved, invalid and duplicate keys are skipped.');
expect($registry['component']['owner'] === 'example' && $registry['component']['bootstrap'] === 'trusted.php',
    'Owner and bootstrap are set from discovery.');
expect(af_post_sync_valid_values(['label' => 'Тестовый текст']), 'Strings only.');
expect(!af_post_sync_valid_values(['label' => str_repeat('x', 257)]), 'Bound field length.');
expect(!af_post_sync_valid_values(['nested' => ['script' => true]]), 'Reject nested content.');
expect(!af_post_sync_valid_values(['invalid key' => 'value']), 'Canonical field keys.');

echo "PASS AF Post Sync contract and thread permissions\n";
