<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}

require_once __DIR__.'/advancedchronology.php';
require_once __DIR__.'/modules/presentation.php';
require_once __DIR__.'/modules/diagnostics.php';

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
                if ($section === 'diagnostics' && $mybb->get_input('operation') === 'scan') {
                    self::scan($config);
                    return;
                }
                self::submit($section, $config);
                $operation = $mybb->get_input('operation');
                $result = $section === 'diagnostics' ? match ($operation) {
                    'replay', 'repair' => 'diagnostic_restored',
                    'recover' => 'diagnostic_registered',
                    default => 'saved',
                } : 'saved';
                flash_message(af_achron_t($result), 'success');
                $target = in_array($operation, ['replay', 'repair', 'recover', 'refresh', 'retry'], true)
                    ? '&tid='.$mybb->get_input('tid', MyBB::INPUT_INT) : '';
                admin_redirect(self::URL.'&section='.$section.$target);
                return;
            }
            match ($section) {
                'settings' => self::settings($config),
                'calendar' => self::calendar($config),
                'types' => self::types(),
                'legacy' => self::legacy($config),
                'diagnostics' => self::diagnostics($config),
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

    private static function diagnostics(array $config): void
    {
        global $db, $mybb;
        echo '<h3>'.af_achron_e(af_achron_t('configuration')).'</h3><ul>';
        foreach (['advancedthreadfields', 'knowledgebase', 'characterworkflow', 'advancedalertsandmentions', 'advancedaccountswitcher', 'adaptivethemeframework'] as $source) {
            echo '<li>'.af_achron_e($source).' · '.af_achron_e(af_achron_t(af_is_addon_enabled($source) ? 'active' : 'unavailable')).'</li>';
        }
        echo '</ul>';
        if ($mybb->get_input('tid', MyBB::INPUT_INT) > 0) {
            self::diagnosticPreview($mybb->get_input('tid', MyBB::INPUT_INT));
        }
        if ($db->table_exists('af_achron_diagnostic')) {
            self::diagnosticOverview($config);
        } else {
            echo '<p>'.af_achron_e(af_achron_t('diagnostic_update')).'</p>';
        }

        $candidates = AF_AchronStorage::rows('SELECT c.tid FROM '.AF_AchronStorage::table('candidate').' c JOIN '.
            AF_AchronStorage::native('threads').' t ON t.tid=c.tid WHERE '.af_achron_read_where().' ORDER BY c.tid LIMIT 25');
        foreach ($candidates as $candidate) {
            $tid = (int)$candidate['tid'];
            try {
                $thread = af_achron_native_thread($tid);
                if (!$thread || !af_achron_can_manage($thread)) {
                    continue;
                }
                $projection = af_achron_saved_metadata($thread, $config['calendar_id'], false);
                echo '<p>#'.$tid.' · '.af_achron_e($thread['subject']).'</p>';
                self::form('diagnostics', 'registration', af_achron_hidden('tid', (string)$tid).
                    af_achron_hidden('preview', self::projectionToken($thread, $projection)), 'register');
            } catch (DomainException $error) {
                echo '<p>#'.$tid.' · '.af_achron_e(af_achron_t($error->getMessage())).'</p>';
            }
        }
    }

    private static function diagnosticUrl(array $parameters = []): string
    {
        return self::URL.'&section=diagnostics'.($parameters ? '&'.http_build_query($parameters) : '');
    }

    private static function scan(array $config): void
    {
        global $db, $mybb;
        if (!$db->table_exists('af_achron_diagnostic') || (int)$config['revision'] !== $mybb->get_input('revision', MyBB::INPUT_INT)) {
            throw new DomainException('stale');
        }
        $batch = af_achron_scan_batch($mybb->get_input('cursor'), (int)$config['revision']);
        $summary = [];
        foreach ($batch['report'] as $label => $count) {
            $summary[] = af_achron_t($label).' '.$count;
        }
        flash_message(af_achron_e(implode(' · ', $summary)), 'success');
        admin_redirect(self::diagnosticUrl($batch['cursor'] === '' ? [] : ['cursor' => $batch['cursor']]));
    }

    private static function diagnosticOverview(array $config): void
    {
        global $mybb;
        $cursor = $mybb->get_input('cursor');
        $base = $cursor === '' ? [] : ['cursor' => $cursor];
        $fields = af_achron_hidden('revision', (string)$config['revision']);
        echo '<h3>'.af_achron_e(af_achron_t('diagnostic_overview')).'</h3><p>'.
            af_achron_e(af_achron_t('diagnostic_scan_help')).'</p>';
        self::form('diagnostics', 'scan', $fields, 'diagnostic_scan');
        if ($cursor !== '') {
            [$after, $upper] = af_achron_scan_range($cursor);
            $progress = AF_AchronStorage::row('SELECT COUNT(*) AS total,COALESCE(SUM(e.id<=?),0) AS processed'.
                af_achron_from().' WHERE e.id<=? AND '.af_achron_diagnostic_scope(), [$after, $upper]);
            echo '<p>'.af_achron_e(af_achron_t('diagnostic_progress')).' '.(int)$progress['processed'].' / '.(int)$progress['total'].'</p>';
            self::form('diagnostics', 'scan', $fields.af_achron_hidden('cursor', $cursor), 'diagnostic_continue');
        }

        $filters = ['all' => 'any_episodes', 'missing' => 'diagnostic_missing', 'manual' => 'diagnostic_manual',
            'safe' => 'diagnostic_safe', 'identity' => 'identity_unconfirmed', 'checked' => 'diagnostic_checked'];
        $filter = $mybb->get_input('filter');
        $filter = isset($filters[$filter]) ? $filter : 'all';
        echo '<form method="get">'.af_achron_hidden('module', 'advancedfunctionality').
            af_achron_hidden('af_view', 'advancedchronology').af_achron_hidden('section', 'diagnostics').
            af_achron_hidden('cursor', $cursor).af_achron_select('filter', 'diagnostic_filter', array_map('af_achron_t', $filters), $filter).
            ' <button class="submit_button">'.af_achron_e(af_achron_t('submit')).'</button></form>';

        $from = af_achron_from().' LEFT JOIN '.AF_AchronStorage::table('diagnostic').' d ON d.episode_id=e.id AND d.viewer_uid=?'.
            ' AND d.revision=e.revision AND d.config_revision=? AND d.replies=t.replies AND d.lastpost=t.lastpost'.
            ' LEFT JOIN '.AF_AchronStorage::native('posts').' p ON p.pid=e.last_pid AND p.tid=t.tid AND p.visible=1';
        $where = af_achron_diagnostic_scope().match ($filter) {
            'missing' => ' AND d.missing_count>0',
            'manual' => ' AND (d.flags & '.AF_ACHRON_DIAGNOSTIC_MANUAL.')<>0',
            'safe' => ' AND (d.flags & '.AF_ACHRON_DIAGNOSTIC_SAFE.')<>0',
            'identity' => ' AND (d.flags & '.AF_ACHRON_DIAGNOSTIC_IDENTITY.')<>0',
            'checked' => ' AND d.checked_at IS NOT NULL AND (d.flags & '.AF_ACHRON_DIAGNOSTIC_ERROR.')=0',
            default => '',
        };
        $args = [af_achron_uid(), (int)$config['revision']];
        $total = (int)AF_AchronStorage::row('SELECT COUNT(*) AS total'.$from.' WHERE '.$where, $args)['total'];
        $size = 20;
        $pages = max(1, (int)ceil($total / $size));
        $number = max(1, min($pages, $mybb->get_input('diagnostic_page', MyBB::INPUT_INT)));
        $rows = AF_AchronStorage::rows('SELECT e.id,e.tid,e.state,t.subject,t.uid,t.fid,t.visible,t.closed,p.pid,
            d.checked_at,d.flags,d.problem,d.missing_count'.$from.' WHERE '.$where.
            ' ORDER BY e.id LIMIT '.$size.' OFFSET '.(($number - 1) * $size), $args);
        $table = new Table;
        foreach (['episode_info', 'thread_id', 'state', 'diagnostic_problem', 'diagnostic_status', 'diagnostic_missing',
            'diagnostic_last_post', 'diagnostic_action'] as $label) {
            $table->construct_header(af_achron_e(af_achron_t($label)));
        }
        foreach ($rows as $row) {
            if (!af_achron_can_read_thread($row, af_achron_uid())) {
                continue;
            }
            $flags = (int)$row['flags'];
            $status = match (true) {
                !$row['checked_at'] => 'diagnostic_unchecked',
                (bool)($flags & AF_ACHRON_DIAGNOSTIC_ERROR) => 'diagnostic_error',
                (bool)($flags & AF_ACHRON_DIAGNOSTIC_SAFE) && af_achron_can_manage($row) => 'diagnostic_safe',
                (bool)($flags & AF_ACHRON_DIAGNOSTIC_SOURCE) => 'diagnostic_unavailable',
                (bool)($flags & AF_ACHRON_DIAGNOSTIC_IDENTITY) => 'identity_unconfirmed',
                (int)$row['missing_count'] > 0 => 'diagnostic_missing',
                $flags !== 0 => 'diagnostic_manual',
                $row['problem'] === 'diagnostic_restored' => 'diagnostic_restored',
                default => 'diagnostic_clear',
            };
            $tid = (int)$row['tid'];
            $table->construct_cell(self::forumLink(get_thread_link($tid), '#'.(int)$row['id'].' '.$row['subject']));
            $table->construct_cell((string)$tid);
            $table->construct_cell(af_achron_e(af_achron_t($row['state'])));
            $table->construct_cell($row['problem'] ? af_achron_e(af_achron_t($row['problem'])) : '—');
            $table->construct_cell(af_achron_e(af_achron_t($status)).
                ($row['checked_at'] ? '<br>'.af_achron_e(my_date('relative', (int)$row['checked_at'])) : ''));
            $table->construct_cell($row['missing_count'] === null ? '—' : ((int)$row['missing_count'] === 25 ? '25+' : (string)$row['missing_count']));
            $table->construct_cell($row['pid'] ? self::forumLink(get_post_link((int)$row['pid'], $tid), '#'.(int)$row['pid']) : '—');
            $table->construct_cell('<a href="'.af_achron_e(self::diagnosticUrl(['tid' => $tid] + $base)).'">'.
                af_achron_e(af_achron_t('preview')).'</a>');
            $table->construct_row();
        }
        if ($table->num_rows() === 0) {
            $table->construct_cell(af_achron_e(af_achron_t('diagnostic_empty')), ['colspan' => 8]);
            $table->construct_row();
        }
        $table->output(af_achron_t('diagnostics'));
        echo '<p>'.(int)$number.' / '.$pages.' ';
        foreach (['previous' => $number - 1, 'next' => $number + 1] as $label => $target) {
            if ($target >= 1 && $target <= $pages) {
                echo ' <a href="'.af_achron_e(self::diagnosticUrl($base + ['filter' => $filter, 'diagnostic_page' => $target])).'">'.
                    af_achron_e(af_achron_t($label)).'</a> ';
            }
        }
        echo '</p>';
    }

    private static function forumLink(string $path, string $label): string
    {
        return '<a href="'.af_achron_e(rtrim($GLOBALS['mybb']->settings['bburl'], '/').'/'.$path).'">'.af_achron_e($label).'</a>';
    }

    private static function diagnosticPreview(int $tid): void
    {
        $episode = af_achron_episode_for_thread($tid);
        $thread = af_achron_native_thread($tid);
        if (!$episode || !$thread || !af_achron_can_read_thread($thread, af_achron_uid())) {
            throw new DomainException('thread_unavailable');
        }
        $diagnosis = af_achron_diagnose($episode, $thread);
        echo '<h3>'.self::forumLink(get_thread_link($tid), $thread['subject']).'</h3><ul>';
        foreach ($diagnosis['issues'] ?: ['diagnostic_clear'] as $key) {
            echo '<li>'.af_achron_e(af_achron_t($key)).'</li>';
        }
        foreach ($diagnosis['identity'] as [$reason, $application]) {
            echo '<li>'.af_achron_e(af_achron_t($reason)).
                ($application ? ' · '.self::forumLink(get_thread_link($application), af_achron_t('application')) : '').'</li>';
        }
        foreach ($diagnosis['missing'] as $post) {
            echo '<li>'.self::forumLink(get_post_link((int)$post['pid'], $tid), 'PID '.(int)$post['pid']).
                ' · '.af_achron_e(af_achron_t('diagnostic_missing_evidence')).'</li>';
        }
        if (!$diagnosis['plan']) {
            foreach ($diagnosis['ready'] as $pid) {
                echo '<li>'.self::forumLink(get_post_link($pid, $tid), 'PID '.$pid).' · '.
                    af_achron_e(af_achron_t('diagnostic_interrupted')).'</li>';
            }
        }
        echo '</ul>';
        if ($diagnosis['identity']) {
            echo '<p>'.af_achron_e(af_achron_t('diagnostic_identity_help')).' <a href="index.php?module=advancedfunctionality&amp;af_view=knowledgebase">'.
                af_achron_e(af_achron_t('diagnostic_kb')).'</a></p>';
        }
        if (!af_achron_can_manage($thread) || !af_achron_is_game_forum((int)$thread['fid'])) {
            return;
        }
        $fields = af_achron_hidden('tid', (string)$tid).af_achron_hidden('episode_id', (string)$episode['id']).
            af_achron_hidden('revision', (string)$episode['revision']);
        $reason = af_achron_field('reason', 'reason', '', 'text', 'maxlength="400" required');
        if ($diagnosis['missing']) {
            self::form('diagnostics', 'recover', $fields.
                af_achron_hidden('preview', af_achron_missing_token($episode, $thread, $diagnosis['missing'])).$reason, 'diagnostic_register');
        } elseif ($diagnosis['plan']) {
            $plan = $diagnosis['plan'];
            $changes = $plan['changes'];
            $roster = $plan['roster'];
            $next = array_key_exists('current_id', $changes) ? $changes['current_id'] : $episode['current_id'];
            $mode = $episode['mode'] === 'gm' ? 'mode_gm' : $episode['mode'];
            $text = [
                af_achron_t($mode).' · '.af_achron_t('revision').' '.(int)$episode['revision'],
                af_achron_t('current').' '.($roster[(int)$episode['current_id']]['name'] ?? '—').' · '.af_achron_t('diagnostic_turn').' '.(int)$episode['turn_sequence'],
                af_achron_t('participants').' '.implode(' → ', array_column($roster, 'name')),
                af_achron_t('diagnostic_evidence').' #'.$plan['event'].' · IC · '.$roster[$plan['participant']]['name'].' · PID '.$plan['pid'],
                af_achron_t('diagnostic_after').' '.($roster[(int)$next]['name'] ?? '—').
                    ' · '.af_achron_t('diagnostic_turn').' '.($changes['turn_sequence'] ?? (int)$episode['turn_sequence']),
            ];
            echo '<ul><li>'.implode('</li><li>', array_map('af_achron_e', $text)).'</li></ul>';
            self::form('diagnostics', 'replay', $fields.
                af_achron_hidden('preview', af_achron_diagnostic_token($episode, $thread, $diagnosis, 'replay')).$reason, 'diagnostic_apply');
        } elseif (($diagnosis['flags'] & AF_ACHRON_DIAGNOSTIC_MANUAL) && !($diagnosis['flags'] & AF_ACHRON_DIAGNOSTIC_SOURCE)) {
            $roster = af_achron_rosters([(int)$episode['id']], af_achron_uid())[(int)$episode['id']] ?? [];
            $options = [0 => '—'];
            if ($episode['mode'] !== 'free' && $episode['state'] !== 'completed') {
                $options += array_column($roster, 'name', 'id');
            }
            echo '<p>'.af_achron_e(af_achron_t('diagnostic_manual_help')).'</p>';
            self::form('diagnostics', 'repair', $fields.
                af_achron_hidden('preview', af_achron_diagnostic_token($episode, $thread, $diagnosis, 'repair')).
                af_achron_select('participant', 'current', $options, (string)$episode['current_id']).$reason, 'diagnostic_repair');
        }
        echo '<hr>';
        self::form('diagnostics', 'refresh', $fields, 'refresh_source');
        self::form('diagnostics', 'retry', $fields, 'retry');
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
        } elseif ($section === 'diagnostics' && in_array($action, ['recover', 'replay', 'repair', 'retry', 'refresh'], true)) {
            self::submitDiagnostic($action, $revision);
        } elseif ($section === 'diagnostics' && $action === 'registration') {
            $tid = $mybb->get_input('tid', MyBB::INPUT_INT);
            $thread = af_achron_native_thread($tid);
            $candidate = AF_AchronStorage::row('SELECT actor_uid FROM '.AF_AchronStorage::table('candidate').' WHERE tid=?', [$tid]);
            if (!$thread || !$candidate || !af_achron_can_manage($thread)
                || !af_achron_is_game_forum((int)$thread['fid'])) {
                throw new DomainException('thread_unavailable');
            }
            $projection = af_achron_saved_metadata($thread, $config['calendar_id'], false);
            if (!hash_equals(self::projectionToken($thread, $projection), $mybb->get_input('preview'))
                || af_achron_register($tid, (int)$candidate['actor_uid'], false, $projection) === null) {
                throw new DomainException('stale');
            }
            AF_AchronStorage::write('DELETE FROM '.AF_AchronStorage::table('candidate').' WHERE tid=?', [$tid]);
        } else {
            throw new DomainException('forbidden');
        }
        log_admin_action('advancedchronology', $section, $action);
    }

    private static function submitDiagnostic(string $action, int $revision): void
    {
        global $mybb;
        $tid = $mybb->get_input('tid', MyBB::INPUT_INT);
        $id = $mybb->get_input('episode_id', MyBB::INPUT_INT);
        $episode = af_achron_episode_for_thread($tid);
        $thread = af_achron_native_thread($tid);
        if (!$episode || (int)$episode['id'] !== $id || !$thread || !af_achron_can_manage($thread)) {
            throw new DomainException('forbidden');
        }
        if ((int)$episode['revision'] !== $revision) {
            throw new DomainException('stale');
        }
        $token = $mybb->get_input('preview');
        $reason = $mybb->get_input('reason');
        if ($action === 'recover') {
            af_achron_recover_posts($tid, $revision, $token, $reason, $id);
        } elseif ($action === 'refresh') {
            af_achron_sync_episode($tid, 'source_changed', $revision);
        } elseif ($action === 'retry') {
            $result = af_achron_dispatch_events([], 0, $id, $revision);
            if ($result['pending'] && !$result['sent']) {
                throw new DomainException('storage_unavailable');
            }
        } else {
            af_achron_commit_diagnostic($tid, $id, $revision, $action, $token,
                ['reason' => $reason, 'participant' => $mybb->get_input('participant', MyBB::INPUT_INT)]);
        }
    }
}
