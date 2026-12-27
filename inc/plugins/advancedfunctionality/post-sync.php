<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

const AF_POST_SYNC_VERSION = 1;
const AF_POST_SYNC_ACTION = 'af_post_sync';

function af_post_sync_language(string $locale): array
{
    if (str_starts_with($locale, 'russian')) {
        return [
            'af_post_sync_error' => 'Не удалось обновить часть данных темы.',
            'af_post_sync_retry' => 'Обновить данные',
            'af_post_sync_setting_desc' => 'Обновлять данные темы после штатной AJAX-публикации или правки.',
            'af_post_sync_contract' => 'Контракт',
            'af_post_sync_adapter' => 'Нативные Quick Reply и Quick Edit. Требуется проверка установленной темы.',
            'af_post_sync_deprecated' => 'Force Refresh устарел. Прежние настройки сохранены для отката.',
            'af_post_sync_core_settings' => 'Настройки ядра',
        ];
    }
    return [
        'af_post_sync_error' => 'Some thread data could not be refreshed.',
        'af_post_sync_retry' => 'Retry refresh',
        'af_post_sync_setting_desc' => 'Refresh visible thread data after native AJAX posting or editing.',
        'af_post_sync_contract' => 'Contract',
        'af_post_sync_adapter' => 'Native Quick Reply and Quick Edit. Installed theme compatibility requires verification.',
        'af_post_sync_deprecated' => 'Force Refresh is deprecated. Its prior settings are retained for rollback.',
        'af_post_sync_core_settings' => 'Core settings',
    ];
}

function af_post_sync_text(string $key): string
{
    global $lang;
    return $lang->{$key} ?? af_post_sync_language((string)($lang->language ?? 'english'))[$key];
}

function af_post_sync_enabled(): bool
{
    global $mybb;
    return (string)($mybb->settings['af_post_sync_enabled'] ?? '1') === '1';
}

/**
 * Declarations are trusted PHP metadata. Keys from the wire only select entries
 * from this registry; they never supply a filename or a callable.
 */
function af_post_sync_providers(array $addons): array
{
    $providers = [
        'native' => ['owner' => 'mybb', 'read' => 'af_post_sync_native', 'operations' => ['reply', 'visibility'], 'scope' => 'uid'],
    ];
    foreach ($addons as $addon) {
        $owner = $addon['id'] ?? '';
        $entries = $addon['post_sync'] ?? [];
        if (!is_string($owner) || !preg_match('/\A[a-z][a-z0-9_]*\z/', $owner) || !is_array($entries)) {
            continue;
        }
        foreach ($entries as $key => $provider) {
            if (!is_string($key) || !preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $key)
                || isset($providers[$key]) || !is_array($provider)
                || !is_string($provider['read'] ?? null) || !is_string($provider['available'] ?? null)
                || !is_string($addon['bootstrap'] ?? null) || $addon['bootstrap'] === ''
                || !in_array($provider['scope'] ?? null, ['uid', 'pid', 'tid'], true)
                || !is_array($provider['operations'] ?? null) || !$provider['operations']
                || array_filter($provider['operations'],
                    static fn($operation): bool => !in_array($operation, ['reply', 'edit', 'visibility'], true))) {
                continue;
            }
            $providers[$key] = $provider;
            $providers[$key]['owner'] = $owner;
            $providers[$key]['bootstrap'] = $addon['bootstrap'] ?? '';
        }
    }
    return $providers;
}

function af_post_sync_native(array $context): array
{
    global $db;
    $user = $db->fetch_array($db->simple_select('users', 'postnum', 'uid=' . $context['uid']));
    return $user ? ['postnum' => my_number_format($user['postnum'])] : [];
}

function af_post_sync_id($value): int
{
    if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $value)) {
        return 0;
    }
    $id = (int)$value;
    return $id <= 4294967295 && (string)$id === $value ? $id : 0;
}

/** Visible replies only, including for moderators. Deleted notices don't grant access to components. */
function af_post_sync_context(int $tid, int $pid, string $operation): ?array
{
    global $mybb;
    if (empty($mybb->usergroup['canview'])
        || (!empty($mybb->settings['boardclosed']) && empty($mybb->usergroup['canviewboardclosed']))) {
        return null;
    }
    $thread = get_thread($tid);
    if (!$thread || (int)$thread['visible'] !== 1 || str_starts_with((string)$thread['closed'], 'moved|')) {
        return null;
    }
    $fid = (int)$thread['fid'];
    $forum = get_forum($fid);
    $permission = forum_permissions($fid);
    $viewer = (int)$mybb->user['uid'];
    if (!$forum || $forum['type'] !== 'f' || empty($forum['active']) || empty($permission['canview'])
        || empty($permission['canviewthreads'])
        || (!empty($permission['canonlyviewownthreads']) && (!$viewer || (int)$thread['uid'] !== $viewer))
        || !forum_password_validated($forum, true, true)) {
        return null;
    }
    $post = get_post($pid);
    if (!$post || (int)$post['tid'] !== $tid || (int)$post['fid'] !== $fid || (int)$post['visible'] !== 1) {
        return null;
    }
    return ['tid' => $tid, 'pid' => $pid, 'fid' => $fid, 'uid' => (int)$post['uid'],
        'viewer' => $viewer, 'operation' => $operation];
}

/** Fixed number of local buckets. Contains only a minute and request count. */
function af_post_sync_rate_limit(string $address): bool
{
    $bucket = substr(hash('sha256', $address), 0, 2);
    $file = @fopen(MYBB_ROOT . 'cache/af-post-sync-rate-' . $bucket . '.txt', 'c+b');
    if (!$file) {
        return false;
    }
    try {
        if (!flock($file, LOCK_EX | LOCK_NB)) {
            return false;
        }
        $minute = intdiv(TIME_NOW, 60);
        $previous = explode(':', (string)fgets($file, 40), 2);
        $count = (int)($previous[0] ?? 0) === $minute ? (int)($previous[1] ?? 0) : 0;
        if ($count >= 60) {
            return false;
        }
        $record = $minute . ':' . ($count + 1);
        return rewind($file) && ftruncate($file, 0) && fwrite($file, $record) === strlen($record);
    } finally {
        fclose($file);
    }
}

function af_post_sync_json(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    $json = json_encode(['version' => AF_POST_SYNC_VERSION] + $data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    if ($json === false || strlen($json) > 32768) {
        http_response_code(503);
        $json = json_encode(['version' => AF_POST_SYNC_VERSION, 'code' => 'RESPONSE_LIMIT']);
    }
    echo $json;
    exit;
}

function af_post_sync_xmlhttp(): void
{
    global $mybb, $session;
    if (!af_post_sync_enabled()) {
        af_post_sync_json(404, ['code' => 'DISABLED']);
    }
    if ($mybb->request_method !== 'post') {
        header('Allow: POST');
        af_post_sync_json(405, ['code' => 'METHOD']);
    }
    $tid = af_post_sync_id($_POST['tid'] ?? null);
    $pid = af_post_sync_id($_POST['pid'] ?? null);
    $viewer = $_POST['viewer'] ?? null;
    $operation = $_POST['operation'] ?? null;
    $areas = $_POST['areas'] ?? null;
    if (($_POST['version'] ?? null) !== (string)AF_POST_SYNC_VERSION || !$tid || !$pid
        || ($viewer !== '0' && !af_post_sync_id($viewer)) || !in_array($operation, ['reply', 'edit', 'visibility'], true)
        || !is_string($areas) || !preg_match('/\A[a-z][a-z0-9_]{0,31}(?:,[a-z][a-z0-9_]{0,31}){0,7}\z/', $areas)) {
        af_post_sync_json(400, ['code' => 'INPUT']);
    }
    $key = $_POST['my_post_key'] ?? null;
    if (!is_string($key) || strlen($key) > 128 || !verify_post_check($key, true)
        || (int)$viewer !== (int)$mybb->user['uid'] || empty($session->sid)) {
        af_post_sync_json(403, ['code' => 'SESSION']);
    }
    if (!af_post_sync_rate_limit((string)($session->ipaddress ?? $session->sid))) {
        af_post_sync_json(429, ['code' => 'RATE_LIMIT']);
    }
    $context = af_post_sync_context($tid, $pid, $operation);
    if ($context === null) {
        af_post_sync_json(404, ['code' => 'CONTEXT']);
    }

    $providers = af_post_sync_providers(af_discover_addons());
    $data = $failures = [];
    foreach (array_unique(explode(',', $areas)) as $area) {
        $provider = $providers[$area] ?? null;
        if (!$provider || !in_array($operation, $provider['operations'], true)) {
            continue;
        }
        try {
            if ($provider['owner'] !== 'mybb') {
                if (!af_is_addon_enabled($provider['owner'])) {
                    continue;
                }
                require_once $provider['bootstrap'];
                if (!($provider['available'])($context)) {
                    continue;
                }
            }
            if ($provider['scope'] === 'uid' && !$context['uid']) {
                continue;
            }
            $values = ($provider['read'])($context);
            if (!af_post_sync_valid_values($values)) {
                throw new UnexpectedValueException('Invalid provider values');
            }
            if ($values) {
                $data[$area] = ['scope' => $provider['scope'], 'values' => $values];
            }
        } catch (Throwable $error) {
            $failures[$area] = 'PROVIDER_UNAVAILABLE';
        }
    }
    unset($context['fid']);
    af_post_sync_json(200, ['context' => $context, 'areas' => (object)$data, 'failures' => (object)$failures]);
}

/** Text-only field values, no HTML, selectors, callbacks or script in the response. */
function af_post_sync_valid_values($values): bool
{
    if (!is_array($values) || count($values) > 12) {
        return false;
    }
    foreach ($values as $field => $value) {
        if (!is_string($field) || !preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $field)
            || !is_string($value) || strlen($value) > 256) {
            return false;
        }
    }
    return true;
}

/** Request-local stock template decoration. No writes to theme templates. */
function af_post_sync_prepare_native(): void
{
    global $templates;
    if (!af_post_sync_enabled()) {
        return;
    }
    $source = $templates->get('postbit_author_user', 0, 0);
    $needle = '{$lang->postbit_posts} {$post[\'postnum\']}<br />';
    $replacement = '{$lang->postbit_posts} <span data-af-sync-area="native" data-af-sync-field="postnum" '
        . 'data-af-sync-uid="{$post[\'uid\']}">{$post[\'postnum\']}</span><br />';
    // Only decorate the known native text line, never a custom attribute or field.
    $templates->cache['postbit_author_user'] = preg_replace_callback(
        '~^([ \t]*)' . preg_quote($needle, '~') . '(?=\r?$)~m',
        static fn(array $match): string => $match[1] . $replacement,
        $source
    );
    foreach (['postbit', 'postbit_classic'] as $template) {
        $markup = $templates->get($template, 0, 0);
        $stock = '~^([ \t]*)(\{\$post\[\'usertitle\'\]\})(<br />\r?\n)([ \t]*)(\{\$post\[\'userstars\'\]\})(?=\r?$)~m';
        $templates->cache[$template] = preg_replace_callback($stock, static function (array $match): string {
            $uid = ' data-af-sync-uid="{$post[\'uid\']}"';
            return $match[1].'<span data-af-sync-native-decoration="title"'.$uid.'>'.$match[2].'</span>'.$match[3]
                .$match[4].'<span data-af-sync-native-decoration="stars"'.$uid.'>'.$match[5].'</span>';
        }, $markup);
    }
}

function af_post_sync_mark_post(array &$post): void
{
    global $mybb, $pid, $tid;
    if (!af_post_sync_enabled() || empty($post['pid'])) {
        return;
    }
    $id = (int)$post['pid'];
    $reply = THIS_SCRIPT === 'newreply.php' && $mybb->get_input('ajax', MyBB::INPUT_INT)
        && $mybb->get_input('action') === 'do_newreply' && $id === (int)$pid
        && (int)($post['visible'] ?? 0) === 1 && (int)($post['tid'] ?? 0) === (int)$tid;
    if (THIS_SCRIPT !== 'showthread.php' && !$reply) {
        return;
    }
    $post['message'] .= '<span hidden data-af-sync-post="' . $id . '" data-af-sync-author="' . (int)$post['uid']
        . ($reply ? '" data-af-sync-reply="' . $id . '" data-af-sync-thread="' . (int)$tid : '') . '"></span>';
}

function af_post_sync_assets(string $page): string
{
    global $mybb, $thread;
    $context = af_frontend_request_context();
    if ($context['script'] !== 'showthread.php' || $context['admin'] || $context['ajax']) {
        return $page;
    }
    // Skip stale manual template includes as well as the normal legacy delivery.
    $page = (string)preg_replace('~<script\b[^>]*\bsrc\s*=\s*(["\x27])[^"\x27]*?/forcerefresh/assets/forcerefresh\.js(?:\?[^"\x27]*)?\1[^>]*>\s*</script>~i', '', $page);
    $hasPosts = preg_match('~\bid\s*=\s*["\x27]posts["\x27]~i', $page) === 1;
    $manifest = ['id' => 'core', 'frontend' => ['mode' => 'contextual', 'routes' => [],
        'response_rules' => [['has_post_sync_surface' => true]], 'directory_fallback' => false]];
    if (!af_post_sync_enabled() || empty($thread['tid']) || !af_frontend_asset_allowed($manifest, null, $context,
        ['has_post_sync_surface' => $hasPosts])) {
        return $page;
    }
    $areas = [];
    foreach (af_post_sync_providers(af_discover_addons()) as $key => $provider) {
        if ($provider['owner'] === 'mybb' || af_is_addon_enabled($provider['owner'])) {
            $areas[$key] = [$provider['scope'], $provider['operations']];
        }
    }
    $config = '<meta name="af-post-sync" data-version="' . AF_POST_SYNC_VERSION . '" data-tid="' . (int)$thread['tid']
        . '" data-viewer="' . (int)$mybb->user['uid']
        . '" data-areas="' . htmlspecialchars_uni(json_encode($areas)) . '" data-error="'
        . htmlspecialchars_uni(af_post_sync_text('af_post_sync_error'))
        . '" data-retry="' . htmlspecialchars_uni(af_post_sync_text('af_post_sync_retry')) . '">';
    af_add_js_once('/inc/plugins/advancedfunctionality/assets/af-post-sync.js',
        ['scope' => 'front', 'version' => advancedfunctionality_info()['version']]);
    return af_inject_into_head($page, $config);
}
