<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}

require_once __DIR__.'/advancedchronology.php';
require_once __DIR__.'/modules/presentation.php';

final class AF_Admin_AdvancedChronology
{
    private const URL = 'index.php?module=advancedfunctionality&af_view=advancedchronology';

    public static function dispatch(): void
    {
        global $mybb, $page;
        if (empty($mybb->usergroup['cancp'])
            || !check_admin_permissions(['module' => 'advancedfunctionality', 'action' => 'index'], false)) {
            $page->output_error(af_achron_t('forbidden'));
            return;
        }
        if (!AF_AchronStorage::ready()) {
            $page->output_error(af_achron_t('schema_unavailable'));
            return;
        }

        $sections = ['settings', 'calendar', 'types', 'legacy', 'diagnostics'];
        $section = $mybb->get_input('section');
        $section = in_array($section, $sections, true) ? $section : 'settings';
        $tabs = [];
        foreach ($sections as $tab) {
            $tabs[$tab] = ['title' => af_achron_t($tab), 'link' => self::URL.'&section='.$tab];
        }
        $page->output_nav_tabs($tabs, $section);
        $config = af_achron_config();
        try {
            if ($mybb->request_method === 'post') {
                verify_post_check($mybb->get_input('my_post_key'));
                self::submit($section, $config);
                flash_message(af_achron_t('saved'), 'success');
                admin_redirect(self::URL.'&section='.$section);
                return;
            }
            match ($section) {
                'settings' => self::settings($config),
                'calendar' => self::calendar($config),
                'types' => self::types(),
                'legacy' => self::legacy($config),
                'diagnostics' => self::diagnostics(),
            };
        } catch (DomainException $error) {
            $page->output_error(af_achron_t($error->getMessage()));
        } catch (Throwable $error) {
            $page->output_error(af_achron_t('storage_unavailable'));
        }
    }

    private static function form(string $section, string $action, string $fields, string $button = 'submit'): void
    {
        global $mybb;
        echo '<form method="post" action="'.af_achron_e(self::URL.'&section='.$section).'" class="achron-acp-form">'.
            af_achron_hidden('my_post_key', $mybb->post_code).af_achron_hidden('operation', $action).$fields.
            '<p><button type="submit" class="submit_button">'.af_achron_e(af_achron_t($button)).'</button></p></form>';
    }

    private static function settings(array $config): void
    {
        $fields = af_achron_hidden('revision', (string)$config['revision']);
        foreach (['chronology' => 'chronology_enable', 'checker' => 'checker_enable', 'alerts' => 'alerts'] as $key => $label) {
            $fields .= '<p><label><input type="checkbox" name="'.$key.'" value="1"'.($config[$key] ? ' checked' : '').'> '.
                af_achron_e(af_achron_t($label)).'</label></p>';
        }
        foreach (['forums', 'date_required'] as $key) {
            $fields .= '<p>'.af_achron_field($key, $key, implode(',', $config[$key])).'</p>';
        }
        $modes = ['fixed' => af_achron_t('fixed'), 'free' => af_achron_t('free'), 'gm' => af_achron_t('mode_gm')];
        $fields .= '<p>'.af_achron_select('mode', 'mode', $modes, $config['mode']).'</p>'.
            '<p>'.af_achron_field('page_size', 'page_size', (string)$config['page_size'], 'number', 'min="5" max="50"').'</p>'.
            '<p>'.af_achron_field('stale_hours', 'stale_hours', (string)$config['stale_hours'], 'number', 'min="1" max="8760"').'</p>';
        self::form('settings', 'settings', $fields);
    }

    private static function calendar(array $config): void
    {
        $calendar = af_achron_calendar((int)$config['calendar_id']);
        $months = [];
        foreach ($calendar['months'] as $index => $month) {
            $months[] = af_achron_month_label($index + 1, $calendar).' | '.$month['days'];
        }
        self::form('calendar', 'calendar',
            af_achron_hidden('revision', (string)$config['revision']).
            '<p>'.af_achron_field('era', 'calendar_era', $calendar['era']).'</p>'.
            '<p><label>'.af_achron_e(af_achron_t('calendar_months')).'<br><textarea name="months" rows="14" cols="45" required>'.
            af_achron_e(implode("\n", $months)).'</textarea></label></p>');
    }

    private static function types(): void
    {
        $rows = AF_AchronStorage::rows('SELECT id,label,archived,revision FROM '.AF_AchronStorage::table('type').' ORDER BY id LIMIT 100');
        foreach ([...$rows, ['id' => 0, 'label' => '', 'archived' => false, 'revision' => 0]] as $type) {
            echo '<h3>'.($type['id'] ? '#'.(int)$type['id'] : af_achron_e(af_achron_t('type'))).'</h3>';
            self::form('types', 'type', af_achron_hidden('id', (string)$type['id']).
                af_achron_hidden('revision', (string)$type['revision']).
                af_achron_field('label', 'type_label', $type['label'], 'text', 'maxlength="120" required').' '.
                '<label><input type="checkbox" name="archived" value="1"'.($type['archived'] ? ' checked' : '').'> '.
                af_achron_e(af_achron_t('archive')).'</label>');
        }
    }

    private static function legacy(array $config): void
    {
        global $mybb;
        $tid = $mybb->get_input('tid', MyBB::INPUT_INT);
        echo '<p>'.af_achron_e(af_achron_t('legacy_help')).'</p>';
        if ($config['forums']) {
            $rows = AF_AchronStorage::rows('SELECT t.tid,t.subject FROM '.AF_AchronStorage::native('threads').' t LEFT JOIN '.
                AF_AchronStorage::table('episode').' e ON e.tid=t.tid WHERE '.af_achron_read_where().
                ' AND e.id IS NULL ORDER BY t.tid DESC LIMIT 25');
            echo '<ul>';
            foreach ($rows as $row) {
                echo '<li><a href="'.af_achron_e(self::URL.'&section=legacy&tid='.$row['tid']).'">#'.(int)$row['tid'].' '.
                    af_achron_e($row['subject']).'</a></li>';
            }
            echo '</ul>';
        }
        echo '<form method="get">'.af_achron_hidden('module', 'advancedfunctionality').
            af_achron_hidden('af_view', 'advancedchronology').af_achron_hidden('section', 'legacy').
            af_achron_field('tid', 'thread_id', $tid ? (string)$tid : '', 'number', 'min="1" required').
            ' <button class="submit_button">'.af_achron_e(af_achron_t('preview')).'</button></form>';
        if (!$tid) {
            return;
        }
        $thread = af_achron_native_thread($tid);
        if (!$thread || !af_achron_can_read_thread($thread, af_achron_uid()) || !af_achron_is_game_forum((int)$thread['fid'])
            || af_achron_episode_for_thread($tid)) {
            throw new DomainException('thread_unavailable');
        }
        $projection = af_achron_saved_metadata($thread, $config['calendar_id'], true);
        echo '<h3>'.af_achron_e($thread['subject']).'</h3><dl>';
        $source = json_decode($projection['source_json'], true, 16, JSON_THROW_ON_ERROR);
        foreach (($source['values'] ?? []) as $field => $value) {
            echo '<dt>'.af_achron_e($field).'</dt><dd>'.af_achron_e($value === '' ? '—' : $value).'</dd>';
        }
        echo '</dl>';
        self::form('legacy', 'register', af_achron_hidden('tid', (string)$tid).
            af_achron_hidden('preview', self::projectionToken($thread, $projection)), 'register');
    }

    private static function projectionToken(array $thread, array $projection): string
    {
        global $mybb;
        return hash_hmac('sha256', json_encode([$thread['tid'], $thread['fid'], $projection], JSON_THROW_ON_ERROR),
            (string)$mybb->post_code);
    }

    private static function diagnostics(): void
    {
        echo '<h3>'.af_achron_e(af_achron_t('configuration')).'</h3><ul>';
        foreach (['advancedthreadfields', 'knowledgebase', 'characterworkflow', 'advancedalertsandmentions', 'advancedaccountswitcher', 'adaptivethemeframework'] as $source) {
            echo '<li>'.af_achron_e($source).' · '.af_achron_e(af_achron_t(af_is_addon_enabled($source) ? 'active' : 'unavailable')).'</li>';
        }
        echo '</ul>';
        foreach (['candidate' => 'candidates', 'outbox' => 'outbox'] as $table => $label) {
            $filter = $table === 'outbox' ? " WHERE delivery_state='pending'" : '';
            $row = AF_AchronStorage::row('SELECT COUNT(*) AS count FROM '.AF_AchronStorage::table($table).$filter);
            echo '<p>'.af_achron_e(af_achron_t($label)).' · '.(int)$row['count'].'</p>';
        }
        self::form('diagnostics', 'retry', '', 'retry');
        $candidates = AF_AchronStorage::rows('SELECT c.tid FROM '.AF_AchronStorage::table('candidate').' c JOIN '.
            AF_AchronStorage::native('threads').' t ON t.tid=c.tid WHERE '.af_achron_read_where().' ORDER BY c.tid LIMIT 25');
        foreach ($candidates as $candidate) {
            $tid = (int)$candidate['tid'];
            try {
                $thread = af_achron_native_thread($tid);
                $projection = af_achron_saved_metadata($thread, af_achron_config()['calendar_id'], false);
                echo '<p>#'.$tid.' · '.af_achron_e($thread['subject']).'</p>';
                self::form('diagnostics', 'registration', af_achron_hidden('tid', (string)$tid).
                    af_achron_hidden('preview', self::projectionToken($thread, $projection)), 'register');
            } catch (DomainException $error) {
                echo '<p>#'.$tid.' · '.af_achron_e(af_achron_t($error->getMessage())).'</p>';
            }
        }
        $rows = AF_AchronStorage::rows('SELECT e.tid,e.revision,e.issue,t.subject FROM '.AF_AchronStorage::table('episode').
            ' e LEFT JOIN '.AF_AchronStorage::native('threads')." t ON t.tid=e.tid WHERE e.issue<>'' OR t.tid IS NULL ORDER BY e.id DESC LIMIT 50");
        foreach ($rows as $row) {
            echo '<div><p>#'.(int)$row['tid'].' · '.af_achron_e(af_achron_t($row['issue'] ?: 'thread_unavailable')).'</p>';
            self::form('diagnostics', 'refresh', af_achron_hidden('tid', (string)$row['tid']).
                af_achron_hidden('revision', (string)$row['revision']), 'refresh_source');
            echo '</div>';
        }
    }

    private static function forumIds(string $input): array
    {
        $fids = [];
        foreach (preg_split('/[ ,]+/', trim($input), -1, PREG_SPLIT_NO_EMPTY) as $piece) {
            if (!ctype_digit($piece) || (int)$piece <= 0 || (get_forum((int)$piece)['type'] ?? '') !== 'f') {
                throw new DomainException('invalid_metadata');
            }
            $fids[] = (int)$piece;
        }
        if (count($fids) > 200) {
            throw new DomainException('invalid_metadata');
        }
        return array_values(array_unique($fids));
    }

    private static function submit(string $section, array $config): void
    {
        global $mybb;
        $action = $mybb->get_input('operation');
        $revision = $mybb->get_input('revision', MyBB::INPUT_INT);
        if ($section === 'settings' && $action === 'settings') {
            $forums = self::forumIds($mybb->get_input('forums'));
            $required = self::forumIds($mybb->get_input('date_required'));
            $mode = $mybb->get_input('mode');
            $size = $mybb->get_input('page_size', MyBB::INPUT_INT);
            $hours = $mybb->get_input('stale_hours', MyBB::INPUT_INT);
            if (array_diff($required, $forums) || !in_array($mode, ['fixed', 'free', 'gm'], true)
                || $size < 5 || $size > 50 || $hours < 1 || $hours > 8760) {
                throw new DomainException('invalid_metadata');
            }
            $data = ['forums' => $forums, 'date_required' => $required, 'mode' => $mode, 'page_size' => $size, 'stale_hours' => $hours];
            foreach (['alerts', 'chronology', 'checker'] as $key) {
                $data[$key] = $mybb->get_input($key) === '1';
            }
            if (AF_AchronStorage::write('UPDATE '.AF_AchronStorage::table('meta').
                ' SET config_json=?,config_revision=config_revision+1 WHERE id=1 AND config_revision=?',
                [json_encode($data, JSON_THROW_ON_ERROR), $revision]) !== 1) {
                throw new DomainException('stale');
            }
        } elseif ($section === 'calendar' && $action === 'calendar') {
            $months = [];
            foreach (preg_split('/\R/u', $mybb->get_input('months'), -1, PREG_SPLIT_NO_EMPTY) as $line) {
                $parts = explode('|', $line);
                $months[] = ['name' => trim($parts[0]), 'days' => count($parts) === 2 ? trim($parts[1]) : null];
            }
            $definition = af_achron_calendar_definition($mybb->get_input('era'), $months);
            AF_AchronStorage::transaction(static function () use ($definition, $revision): void {
                AF_AchronStorage::write('INSERT INTO '.AF_AchronStorage::table('calendar').' (definition,created_at) VALUES (?,?)',
                    [json_encode($definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), time()]);
                $id = AF_AchronStorage::insertId();
                if (AF_AchronStorage::write('UPDATE '.AF_AchronStorage::table('meta').
                    ' SET calendar_id=?,config_revision=config_revision+1 WHERE id=1 AND config_revision=?', [$id, $revision]) !== 1) {
                    throw new DomainException('stale');
                }
            });
        } elseif ($section === 'types' && $action === 'type') {
            $id = $mybb->get_input('id', MyBB::INPUT_INT);
            $label = trim($mybb->get_input('label'));
            $archived = $mybb->get_input('archived') === '1' ? 1 : 0;
            $table = AF_AchronStorage::table('type');
            if ($label === '' || my_strlen($label) > 120) {
                throw new DomainException('invalid_type');
            }
            if ($id === 0) {
                AF_AchronStorage::write("INSERT INTO $table (label,archived) VALUES (?,?)", [$label, $archived]);
            } elseif (AF_AchronStorage::write("UPDATE $table SET label=?,archived=?,revision=revision+1 WHERE id=? AND revision=?",
                [$label, $archived, $id, $revision]) !== 1) {
                throw new DomainException('stale');
            }
        } elseif ($section === 'legacy' && $action === 'register') {
            $tid = $mybb->get_input('tid', MyBB::INPUT_INT);
            $thread = af_achron_native_thread($tid);
            if (!$thread || !af_achron_can_read_thread($thread, af_achron_uid()) || !af_achron_is_game_forum((int)$thread['fid'])) {
                throw new DomainException('thread_unavailable');
            }
            $projection = af_achron_saved_metadata($thread, $config['calendar_id'], true);
            if (!hash_equals(self::projectionToken($thread, $projection), $mybb->get_input('preview'))) {
                throw new DomainException('stale');
            }
            if (af_achron_register($tid, af_achron_uid(), true, $projection) === null) {
                throw new DomainException('stale');
            }
        } elseif ($section === 'diagnostics' && $action === 'retry') {
            $result = af_achron_dispatch_events();
            if ($result['pending'] && $result['sent'] === 0) {
                throw new DomainException('storage_unavailable');
            }
        } elseif ($section === 'diagnostics' && $action === 'registration') {
            $tid = $mybb->get_input('tid', MyBB::INPUT_INT);
            $thread = af_achron_native_thread($tid);
            $candidate = AF_AchronStorage::row('SELECT actor_uid FROM '.AF_AchronStorage::table('candidate').' WHERE tid=?', [$tid]);
            if (!$thread || !$candidate || !af_achron_can_read_thread($thread, af_achron_uid())
                || !af_achron_is_game_forum((int)$thread['fid'])) {
                throw new DomainException('thread_unavailable');
            }
            $projection = af_achron_saved_metadata($thread, $config['calendar_id'], false);
            if (!hash_equals(self::projectionToken($thread, $projection), $mybb->get_input('preview'))
                || af_achron_register($tid, (int)$candidate['actor_uid'], false, $projection) === null) {
                throw new DomainException('stale');
            }
            AF_AchronStorage::write('DELETE FROM '.AF_AchronStorage::table('candidate').' WHERE tid=?', [$tid]);
        } elseif ($section === 'diagnostics' && $action === 'refresh') {
            $tid = $mybb->get_input('tid', MyBB::INPUT_INT);
            af_achron_sync_episode($tid, 'source_changed', $revision);
        } else {
            throw new DomainException('forbidden');
        }
        log_admin_action('advancedchronology', $section, $action);
    }
}
