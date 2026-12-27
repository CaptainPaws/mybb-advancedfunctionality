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
        $configured = PLHub_Storage::configuration();
        $path = is_string($configured['path']) ? $configured['path'] : '';
        $plan = null;
        $diagnosis = '';
        try {
            if ($mybb->request_method === 'post') {
                verify_post_check($mybb->get_input('my_post_key'));
                $path = trim($mybb->get_input('storage_path'));
                $plan = self::plan($path, $configured);
                if ($mybb->get_input('storage_submit') === 'save') {
                    if ($mybb->get_input('storage_aliases') !== '1'
                        || !hash_equals(self::token($plan, $configured), $mybb->get_input('storage_plan'))) {
                        throw new RuntimeException('STORAGE_PLAN_CHANGED');
                    }
                    self::save($plan, $configured);
                    flash_message(self::escape(self::label('storage_ready')), 'success');
                    admin_redirect(self::URL);
                }
            } else {
                new PLHub_Storage();
            }
        } catch (RuntimeException $error) {
            $diagnosis = $error->getMessage();
            $plan = null;
        }

        $page->add_breadcrumb_item('PluginLoaderHub', 'index.php?module=pluginloaderhub');
        $page->add_breadcrumb_item(self::label('storage_setup'), self::URL);
        $page->output_header('PluginLoaderHub');
        $shared = is_callable(['AF_Admin_UI', 'globalEnabled']) && AF_Admin_UI::globalEnabled();
        echo '<section class="'.($shared ? 'af-acp-root ' : '').'af-plhub">';
        if ($shared) {
            AF_Admin_UI::heading('installation', 'PluginLoaderHub', self::label('storage_setup'));
        } else {
            echo '<h2>'.self::escape(self::label('storage_setup')).'</h2>';
        }
        if ($diagnosis !== '') {
            $page->output_error(self::escape(self::label($diagnosis).' ['.$diagnosis.']'));
        }
        $table = new Table();
        $table->construct_header(self::escape(self::label('dependency')));
        $table->construct_header(self::escape(self::label('status')));
        $rows = [
            'ZipArchive' => class_exists('ZipArchive') ? 'available' : 'missing',
            self::label('storage_owner') => 'available',
            self::label('storage_setup') => $plan !== null ? 'storage_checked'
                : ($diagnosis === '' ? 'storage_ready' : $diagnosis),
            self::label('storage_access') => $plan !== null || $diagnosis === '' ? 'storage_checked'
                : (in_array($diagnosis, ['STORAGE_WRITE', 'STORAGE_INACCESSIBLE'], true) ? $diagnosis : 'unknown'),
            self::label('storage_safety') => $plan !== null || $diagnosis === '' ? 'storage_checked'
                : (in_array($diagnosis, ['STORAGE_PUBLIC', 'STORAGE_SYMLINK', 'STORAGE_MODE'], true) ? $diagnosis : 'unknown'),
        ];
        foreach ($rows as $label => $status) {
            $table->construct_cell(self::escape($label));
            $table->construct_cell($shared
                ? AF_Admin_UI::badge(self::label($status), in_array($status, ['available', 'storage_checked', 'storage_ready'], true) ? 'success' : 'pending')
                : self::escape(self::label($status)));
            $table->construct_row();
        }
        $table->output(self::escape(self::label('diagnostics')));

        if ($configured['server']) {
            echo '<p>'.self::escape(self::label('storage_server_locked')).'</p>';
        }
        $suggestion = $configured['path'] === '' ? self::suggestion() : null;
        if ($suggestion !== null && $path === '') {
            $path = $suggestion;
            echo '<p>'.self::escape(self::label('storage_suggestion')).'</p>';
        }
        echo '<p>'.self::escape(self::label('storage_server_help')).'</p>';
        $form = new Form(self::escape(self::URL), 'post');
        $action = $plan !== null && !$configured['server'] ? 'save' : 'check';
        echo $form->generate_hidden_field('storage_submit', $action);
        if ($action === 'save') {
            echo $form->generate_hidden_field('storage_plan', self::token($plan, $configured));
        }
        $panel = new FormContainer(self::escape(self::label('storage_location')));
        if ($configured['path'] !== '' || $plan !== null) {
            echo $form->generate_hidden_field('storage_path', $path);
            $input = '<code>'.self::escape($path).'</code>';
        } else {
            $input = $form->generate_text_box('storage_path', $path, ['id' => 'plhub_storage_path']);
        }
        $panel->output_row(self::escape(self::label('storage_location')), self::escape(self::label('storage_path_help')),
            $input, 'plhub_storage_path');
        if ($plan !== null && !$configured['server']) {
            $panel->output_row(self::escape(self::label($plan['exists'] ? 'storage_attach' : 'storage_create')),
                self::escape(self::label('storage_aliases_help')),
                '<label><input type="checkbox" name="storage_aliases" value="1" required> '.self::escape(self::label('storage_aliases')).'</label>');
        }
        $panel->end();
        $form->output_submit_wrapper([$form->generate_submit_button(
            self::label($action === 'save' ? 'storage_confirm' : 'storage_check'))]);
        $form->end();
        if ($plan !== null && $configured['path'] === '') {
            echo '<p><a href="'.self::escape(self::URL).'">'.self::escape(self::label('storage_choose_again')).'</a></p>';
        }
        echo '</section>';
        $page->output_footer();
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

    private static function suggestion(): ?string
    {
        try {
            $roots = PLHub_Storage::roots();
            $path = rtrim(dirname($roots['public']), '/').'/.pluginloaderhub-'.substr(hash('sha256', $roots['forum']), 0, 12);
            return PLHub_Storage::inspect($path, true)['path'];
        } catch (RuntimeException $error) {
            return null;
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
