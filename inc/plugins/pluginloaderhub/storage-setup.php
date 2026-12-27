<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    exit;
}

final class PLHub_Storage_Setup
{
    public const URL = 'index.php?module=pluginloaderhub&action=storage';

    public static function allowed(): bool
    {
        global $mybb;
        return pluginloaderhub_admin_allowed('settings') && is_super_admin($mybb->user['uid']);
    }

    public static function dispatch(): void
    {
        global $mybb, $page, $lang;

        if (!self::allowed()) {
            http_response_code(403);
            exit(self::escape($lang->access_denied));
        }
        $configured = null;
        $path = '';
        $plan = null;
        $diagnosis = '';
        $isPost = $mybb->request_method === 'post';
        $wizardAvailable = in_array($GLOBALS['db']->type, ['mysql', 'mysqli'], true);
        try {
            $configured = PLHub_Storage::configuration();
            $path = is_string($configured['path']) ? $configured['path'] : '';
            if ($isPost) {
                if (!verify_post_check($mybb->get_input('my_post_key'), true)) {
                    throw new RuntimeException('INVALID_POST_KEY');
                }
                $path = trim($mybb->get_input('storage_path'));
                $plan = self::plan($path, $configured);
                if ($mybb->get_input('storage_submit') === 'save') {
                    if ($mybb->get_input('storage_aliases') !== '1'
                        || !hash_equals(self::token($plan, $configured), $mybb->get_input('storage_plan'))) {
                        throw new RuntimeException('STORAGE_PLAN_CHANGED');
                    }
                    self::save($plan, $configured);
                    flash_message(self::escape(self::label('storage_ready')), 'success');
                    http_response_code(303);
                    admin_redirect('index.php?module=pluginloaderhub&action=packages');
                }
            } else {
                PLHub_Storage::inspect($configured['path']);
            }
        } catch (RuntimeException $error) {
            $diagnosis = $error->getMessage();
            $plan = null;
        }

        $firstRun = $configured !== null && $configured['path'] === '';
        $server = !empty($configured['server']);
        $canSave = $configured !== null && !$server && $wizardAvailable;
        $suggestion = $firstRun && !$isPost && $path === '' ? self::suggestion() : null;
        if ($suggestion !== null) {
            $path = $suggestion['path'];
        }

        $page->add_breadcrumb_item('PluginLoaderHub', 'index.php?module=pluginloaderhub');
        $page->add_breadcrumb_item(self::label('storage_setup'), self::URL);
        $page->output_header(self::label('storage_setup'));
        $shared = is_callable(['AF_Admin_UI', 'globalEnabled']) && AF_Admin_UI::globalEnabled();
        echo '<section class="'.($shared ? 'af-acp-root ' : '').'af-plhub">';
        if ($shared) {
            AF_Admin_UI::heading('installation', self::label('storage_setup'), self::label('storage_intro'));
        } else {
            echo '<h2>'.self::escape(self::label('storage_setup')).'</h2>'
                .'<p>'.self::escape(self::label('storage_intro')).'</p>';
        }
        if ($diagnosis !== '' && $diagnosis !== 'STORAGE_NOT_CONFIGURED') {
            $page->output_error(self::escape(self::label($diagnosis).' ['.$diagnosis.']'));
        }

        echo '<div class="af-acp-columns af-storage-columns"><div class="af-acp-panel">';
        if ($firstRun) {
            echo '<p class="af-acp-alert" role="status">'.self::escape(self::label('storage_first_run')).'</p>';
        }
        if ($server || !$wizardAvailable) {
            echo '<p>'.self::escape(self::label($server ? 'storage_server_locked' : 'STORAGE_SERVER_REQUIRED')).'</p>';
        }
        if ($suggestion !== null) {
            if ($suggestion['error'] === '') {
                echo '<p>'.self::escape(self::label('storage_suggestion')).'</p>';
            } else {
                echo '<p>'.self::escape(self::label('storage_no_suggestion').' '.self::label($suggestion['error'])).'</p>';
            }
        }
        if ($canSave && ($firstRun || $plan !== null || $diagnosis !== '')) {
            $form = new Form(self::escape(self::URL), 'post');
            $action = $plan !== null ? 'save' : 'check';
            echo $form->generate_hidden_field('storage_submit', $action);
            if ($action === 'save') {
                echo $form->generate_hidden_field('storage_plan', self::token($plan, $configured));
            }
            $panel = new FormContainer(self::escape(self::label('storage_location')));
            if (!$firstRun || $plan !== null) {
                echo $form->generate_hidden_field('storage_path', $path);
                $input = '<code>'.self::escape($path).'</code>';
            } else {
                $input = $form->generate_text_box('storage_path', $path, ['id' => 'plhub_storage_path']);
            }
            $panel->output_row(self::escape(self::label('storage_location')),
                self::escape(self::label('storage_path_help')), $input, 'plhub_storage_path');
            if ($plan !== null) {
                $panel->output_row(self::escape(self::label($plan['exists'] ? 'storage_attach' : 'storage_create')),
                    self::escape(self::label('storage_aliases_help')),
                    '<label><input type="checkbox" name="storage_aliases" value="1" required> '
                    .self::escape(self::label('storage_aliases')).'</label>');
            }
            $panel->end();
            $buttons = [$form->generate_submit_button(self::label(
                $action === 'save' ? ($plan['exists'] ? 'storage_confirm' : 'storage_create_confirm') : 'storage_check'
            ))];
            if ($plan !== null && $firstRun) {
                $buttons[] = '<a href="'.self::escape(self::URL).'">'.self::escape(self::label('storage_choose_again')).'</a>';
            }
            $form->output_submit_wrapper($buttons);
            $form->end();
        } elseif ($path !== '') {
            echo '<p><code>'.self::escape($path).'</code></p>';
        }
        if ($firstRun || $diagnosis !== '') {
            echo '<p>'.self::escape(self::label('storage_server_help')).'</p>';
        }
        if (!$firstRun) {
            echo '<p><a href="index.php?module=pluginloaderhub&amp;action=diagnostics">'
                .self::escape(self::label('diagnostics')).'</a></p>';
        }
        echo '</div><div>';
        self::checks($plan ?? $suggestion['inspection'] ?? null, $diagnosis, $server, $shared);
        echo '</div></div></section>';
        $page->output_footer();
    }

    private static function checks(?array $plan, string $diagnosis, bool $server, bool $shared): void
    {
        $table = new Table();
        $table->construct_header(self::escape(self::label('dependency')));
        $table->construct_header(self::escape(self::label('status')));
        $passed = $plan !== null || $diagnosis === '';
        $rows = [
            'PHP' => PHP_VERSION,
            'ZipArchive' => class_exists('ZipArchive') ? 'available' : 'missing',
            self::label('storage_setup') => $plan !== null ? ($plan['exists'] ? 'storage_checked' : 'storage_can_create')
                : ($diagnosis === '' ? 'storage_ready' : $diagnosis),
            self::label('storage_safety') => $passed ? 'storage_checked'
                : (in_array($diagnosis, ['STORAGE_PUBLIC', 'STORAGE_SYMLINK', 'STORAGE_MODE'], true) ? $diagnosis : 'unknown'),
            self::label('storage_access') => $passed ? 'storage_checked'
                : (in_array($diagnosis, ['STORAGE_WRITE', 'STORAGE_INACCESSIBLE'], true) ? $diagnosis : 'unknown'),
            self::label('storage_filesystem') => $passed ? 'storage_checked'
                : (in_array($diagnosis, ['STORAGE_FILESYSTEM', 'STORAGE_SPACE'], true) ? $diagnosis : 'unknown'),
        ];
        if ($server) {
            $rows[self::label('storage_configuration')] = 'storage_from_server';
        }
        foreach ($rows as $label => $status) {
            $table->construct_cell(self::escape($label));
            $table->construct_cell($shared
                ? AF_Admin_UI::badge(self::label($status), match (true) {
                    $label === 'PHP', in_array($status, ['available', 'storage_checked', 'storage_ready', 'storage_can_create'], true) => 'success',
                    default => 'pending',
                })
                : self::escape(self::label($status)));
            $table->construct_row();
        }
        $table->output(self::escape(self::label('diagnostics')));
    }

    private static function plan(string $path, array $configured): array
    {
        if ($configured['path'] !== '' && (!is_string($configured['path'])
            || rtrim($configured['path'], '/') !== rtrim($path, '/'))) {
            throw new RuntimeException('STORAGE_CONFIGURATION_CHANGED');
        }
        return PLHub_Storage::inspect($path, !$configured['server']);
    }

    private static function token(array $plan, array $configured): string
    {
        return hash('sha256', serialize([$plan, $configured]));
    }

    private static function save(array $plan, array $configured): void
    {
        global $db;
        if ($configured['server']) {
            throw new RuntimeException('STORAGE_CONFIGURATION_CHANGED');
        }
        // Serialize initial setup across ACP requests using a database lock tied to this installation.
        $lockName = 'plhub_'.substr(hash('sha256', serialize([TABLE_PREFIX, MYBB_ROOT])), 0, 48);
        if (!in_array($db->type, ['mysql', 'mysqli'], true)) {
            throw new RuntimeException('STORAGE_SERVER_REQUIRED');
        }
        $lock = $db->write_query("SELECT GET_LOCK('".$lockName."', 0) AS acquired");
        if ((int)$db->fetch_field($lock, 'acquired') !== 1) {
            throw new RuntimeException('STORAGE_BUSY');
        }

        try {
            if (PLHub_Storage::configuration() !== $configured
                || self::plan($plan['path'], $configured) !== $plan) {
                throw new RuntimeException('STORAGE_PLAN_CHANGED');
            }
            if (!$plan['exists'] && !@mkdir($plan['path'], 0700)) {
                throw new RuntimeException('STORAGE_WRITE');
            }
            PLHub_Storage::inspect($plan['path']);
            $db->replace_query('datacache', [
                'title' => PLHub_Storage::CONFIG_KEY,
                'cache' => $db->escape_string(serialize(['path' => $plan['path']])),
            ], '', false);
            if (PLHub_Storage::configuration()['path'] !== $plan['path']) {
                throw new RuntimeException('STORAGE_CONFIGURATION_WRITE');
            }
            new PLHub_Storage();
        } finally {
            $db->write_query("SELECT RELEASE_LOCK('".$lockName."')");
        }
    }

    private static function suggestion(): array
    {
        try {
            $roots = PLHub_Storage::roots();
            $path = rtrim(dirname($roots['public']), '/').'/.pluginloaderhub-'.substr(hash('sha256', $roots['forum']), 0, 12);
            $inspection = PLHub_Storage::inspect($path, true);
            return ['path' => $inspection['path'], 'error' => '', 'inspection' => $inspection];
        } catch (RuntimeException $error) {
            return ['path' => '', 'error' => $error->getMessage()];
        }
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars_uni($value);
    }

    private static function label(string $key): string
    {
        return $GLOBALS['lang']->{'plhub_'.$key} ?? $key;
    }
}
