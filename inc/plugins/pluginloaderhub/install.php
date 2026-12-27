<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

require_once __DIR__.'/storage.php';

final class PLHub_Install
{
    private const CACHE = 'plhub_install_resources';
    private const ACTIVATE = 'index.php?module=config-plugins&action=activate&plugin=pluginloaderhub';
    private const REPAIR = 'index.php?module=config-plugins&action=plhub_resources';
    private const LIST = 'index.php?module=config-plugins';

    /** Historic generated files and the canonical 2.0 copies, normalized for line endings. */
    private const LEGACY = [
        'module_meta.php' => [
            '6a0c4a324e18111ff506e269afe315a93fe63e6aa2fa6b9605d473363bc8facd',
            'b153c81e19cea15d7526839bcc7ed02c2fb3002479a9a3654e683f975ad1dedd',
        ],
        'index.php' => [
            '80fc886937e3f45354bdf8acd17c5a8b0209a8843f41dbc7957d6fc2530dea86',
            '8fb0176971d36471c6c7a907899a7cd04ac29d725d9c43882b0b0d51b39e9ffe',
        ],
    ];

    public static function activate(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        self::deploy(self::ACTIVATE);
        $done = true;
    }

    public static function repair(): void
    {
        global $mybb;
        if (!is_super_admin($mybb->user['uid'])) {
            http_response_code(403);
            exit($GLOBALS['lang']->access_denied);
        }
        if ($mybb->request_method !== 'post') {
            self::preview(self::REPAIR);
        }
        self::deploy(self::REPAIR);
        self::redirect('resources_done', 'success');
    }

    public static function uninstall(): void
    {
        try {
            self::locked(function (string $directory): void {
                // Leave customized files in place, including files left by older versions.
                self::apply($directory, true, '');
            });
        } catch (RuntimeException $error) {
            self::redirect($error->getMessage());
        }
    }

    private static function deploy(string $url): void
    {
        global $mybb;
        $confirmed = '';
        if ($mybb->request_method === 'post') {
            verify_post_check($mybb->get_input('my_post_key'));
            if (is_super_admin($mybb->user['uid'])) {
                $confirmed = $mybb->get_input('plhub_resource_plan');
            }
        }
        try {
            $plan = self::locked(static fn(string $directory): ?array => self::apply($directory, false, $confirmed));
        } catch (RuntimeException $error) {
            self::redirect($error->getMessage());
        }
        if ($plan !== null) {
            if (!is_super_admin($mybb->user['uid'])) {
                self::redirect('resources_owner_required');
            }
            self::render($url, $plan);
        }
    }

    private static function preview(string $url): never
    {
        try {
            $directory = self::directory();
            $state = self::state();
            $plan = self::plan($directory, false, $state);
            $plan['pending'] = $state['pending'] !== null;
        } catch (RuntimeException $error) {
            self::redirect($error->getMessage());
        }
        self::render($url, $plan);
    }

    private static function directory(): string
    {
        $admin = defined('MYBB_ADMIN_DIR') ? rtrim(MYBB_ADMIN_DIR, '/') : '';
        if ($admin === '' || realpath($admin) !== $admin || realpath($admin.'/modules') !== $admin.'/modules') {
            throw new RuntimeException('resources_acp_path');
        }
        return $admin.'/modules/pluginloaderhub';
    }

    private static function locked(callable $operation): mixed
    {
        $directory = self::directory();
        if (!PLHub_Storage::parents(dirname($directory), $directory)) {
            throw new RuntimeException('resources_write');
        }
        PLHub_Storage::parents(dirname($directory), $directory, 0755);
        $lock = $directory.'/.resource-install.lock';
        PLHub_Storage::file($lock);
        $handle = @fopen($lock, 'c+b');
        if ($handle === false) {
            throw new RuntimeException('resources_write');
        }
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('resources_busy');
            }
            return $operation($directory);
        } finally {
            fclose($handle);
        }
    }

    private static function state(): array
    {
        global $db;
        $query = $db->simple_select('datacache', 'cache', "title='".self::CACHE."'");
        $raw = $db->fetch_field($query, 'cache');
        if ($raw === false || $raw === null) {
            return ['installed' => [], 'pending' => null, 'backup' => null];
        }
        $state = @unserialize($raw, ['allowed_classes' => false]);
        if (!is_array($state) || ($state['schema'] ?? null) !== 1) {
            throw new RuntimeException('resources_journal');
        }
        return $state;
    }

    private static function save(array $state): void
    {
        global $db;
        $state['schema'] = 1;
        // Keep router backups in the database even when MyBB uses a file cache handler.
        $db->replace_query('datacache', [
            'title' => self::CACHE,
            'cache' => $db->escape_string(serialize($state)),
        ], '', false);
        if (self::state() !== $state) {
            throw new RuntimeException('resources_journal');
        }
    }

    private static function current(string $directory, string $name): ?array
    {
        $path = $directory.'/'.$name;
        PLHub_Storage::parents(dirname($directory), $directory);
        if (!PLHub_Storage::file($path)) {
            return null;
        }
        $mode = fileperms($path);
        $body = @file_get_contents($path, false, null, 0, 131073);
        if ($mode === false || $body === false || strlen($body) > 131072) {
            throw new RuntimeException('resources_read');
        }
        return ['hash' => hash('sha256', $body), 'body' => base64_encode($body), 'mode' => $mode & 0777];
    }

    private static function plan(string $directory, bool $remove, array $state): array
    {
        $path = __DIR__.'/install/resources.php';
        $manifest = is_readable($path) ? require $path : null;
        if (!$remove && (($manifest['owner'] ?? null) !== 'pluginloaderhub' || $manifest['version'] !== PLUGINLOADERHUB_VERSION)) {
            throw new RuntimeException('resources_package');
        }
        if (!$remove) {
            foreach ($manifest['files'] as $source => $resource) {
                if (PLHub_Storage::digest(__DIR__.'/install/'.$source) !== $resource['sha256']) {
                    throw new RuntimeException('resources_package');
                }
            }
        }

        $rows = $display = $fingerprint = [];
        foreach (self::LEGACY as $name => $historic) {
            $before = self::current($directory, $name);
            $resource = $manifest['files']['admin/'.$name] ?? [];
            if (!$remove && ($resource['target'] ?? null) !== '@acp/modules/pluginloaderhub/'.$name) {
                throw new RuntimeException('resources_package');
            }
            $after = $remove ? null : $resource['sha256'];
            $body = $before === null ? '' : base64_decode($before['body'], true);
            $known = $before === null || $before['hash'] === ($state['installed'][$name] ?? null)
                || in_array(hash('sha256', rtrim(str_replace("\r\n", "\n", $body), "\n")), $historic, true)
                || $before['hash'] === ($resource['sha256'] ?? '');
            $status = match (true) {
                ($before['hash'] ?? null) === $after => 'resources_current',
                !$known => 'resources_modified',
                $before === null => 'resources_missing',
                default => 'resources_update',
            };
            $display[$name] = $status;
            $fingerprint[$name] = [$before['hash'] ?? null, $before['mode'] ?? null, $after];
            if ($status !== 'resources_current' && (!$remove || $known)) {
                $rows[$name] = ['before' => $before, 'after' => $after];
            }
        }
        return ['rows' => $rows, 'display' => $display, 'token' => hash('sha256', serialize($fingerprint)),
            'pending' => false];
    }

    private static function apply(string $directory, bool $remove, string $confirmed): ?array
    {
        $state = self::state();
        if ($state['pending'] !== null) {
            self::restore($directory, $state);
            throw new RuntimeException('resources_restored');
        }
        $plan = self::plan($directory, $remove, $state);
        if (!$remove && (in_array('resources_modified', $plan['display'], true) || $confirmed !== '')
            && !hash_equals($plan['token'], $confirmed)) {
            return $plan;
        }
        if (!$plan['rows']) {
            return null;
        }
        $state['pending'] = ['directory' => hash('sha256', $directory), 'rows' => $plan['rows']];
        self::save($state);

        try {
            foreach ($plan['rows'] as $name => $row) {
                self::assertHash($directory, $name, $row['before']['hash'] ?? null);
                if ($row['after'] === null) {
                    if (!@unlink($directory.'/'.$name)) {
                        throw new RuntimeException('resources_write');
                    }
                } else {
                    PLHub_Storage::copy(__DIR__.'/install/admin/'.$name, $directory.'/'.$name, $row['after'],
                        $row['before']['mode'] ?? 0644);
                }
                self::assertHash($directory, $name, $row['after']);
            }
            $committed = $state;
            foreach ($plan['rows'] as $name => $row) {
                if ($remove) {
                    unset($committed['installed'][$name]);
                } else {
                    $committed['installed'][$name] = $row['after'];
                }
            }
            // Retain the most recent replaced originals in MyBB's database-backed cache.
            if (array_filter(array_column($plan['rows'], 'before'))) {
                $committed['backup'] = $state['pending'];
            }
            $committed['pending'] = null;
            self::save($committed);
        } catch (RuntimeException $error) {
            self::restore($directory, $state);
            throw $error;
        }
        return null;
    }

    private static function assertHash(string $directory, string $name, ?string $expected): void
    {
        if ((self::current($directory, $name)['hash'] ?? null) !== $expected) {
            throw new RuntimeException('resources_changed');
        }
    }

    private static function restore(string $directory, array $state): void
    {
        if ($state['pending']['directory'] !== hash('sha256', $directory)) {
            throw new RuntimeException('resources_recovery');
        }
        foreach (array_reverse(self::LEGACY, true) as $name => $_) {
            $row = $state['pending']['rows'][$name] ?? null;
            if ($row === null) {
                continue;
            }
            $before = $row['before'];
            $hash = self::current($directory, $name)['hash'] ?? null;
            if ($hash === ($before['hash'] ?? null)) {
                continue;
            }
            if ($hash !== $row['after']) {
                throw new RuntimeException('resources_recovery');
            }
            if ($before === null) {
                if (!@unlink($directory.'/'.$name)) {
                    throw new RuntimeException('resources_recovery');
                }
            } else {
                $body = base64_decode($before['body'], true);
                if ($body === false || hash('sha256', $body) !== $before['hash']) {
                    throw new RuntimeException('resources_recovery');
                }
                $stream = fopen('php://memory', 'w+b');
                try {
                    if (fwrite($stream, $body) !== strlen($body) || !rewind($stream)) {
                        throw new RuntimeException('resources_recovery');
                    }
                    PLHub_Storage::replace($directory, $directory.'/'.$name, $stream, $before['hash'],
                        strlen($body), $before['mode']);
                } finally {
                    fclose($stream);
                }
            }
            self::assertHash($directory, $name, $before['hash'] ?? null);
        }
        $state['pending'] = null;
        self::save($state);
    }

    private static function render(string $url, array $plan): never
    {
        global $page;
        $page->output_header(self::label('resources'));
        if ($plan['pending']) {
            $page->output_error(htmlspecialchars_uni(self::label('resources_recovery')));
        }
        echo '<ul>';
        foreach ($plan['display'] as $name => $status) {
            echo '<li>'.htmlspecialchars_uni($name.' — '.self::label($status)).'</li>';
        }
        echo '</ul>';
        $form = new Form(htmlspecialchars_uni($url), 'post');
        echo $form->generate_hidden_field('plhub_resource_plan', $plan['token']);
        $form->output_submit_wrapper([$form->generate_submit_button(
            self::label($plan['pending'] ? 'resources_recover' : 'resources_confirm'))]);
        $form->end();
        $page->output_footer();
        exit;
    }

    private static function redirect(string $key, string $type = 'error'): never
    {
        flash_message(htmlspecialchars_uni(self::label($key)), $type);
        admin_redirect(self::LIST);
        exit;
    }

    private static function label(string $key): string
    {
        pluginloaderhub_load_language();
        return $GLOBALS['lang']->{'plhub_'.$key} ?? $key;
    }
}
