<?php
/**
 * AF Addon: CharacterWorkflow
 * Оркестратор модерации анкеты персонажа (ATF + KB + CharacterSheets + moderation).
 */

if (!defined('IN_MYBB')) { die('No direct access'); }
if (!defined('AF_ADDONS')) { /* optional: AF core expected */ }

define('AF_CWF_ID', 'characterworkflow');
define('AF_CWF_TABLE', 'af_character_workflow');
define('AF_CWF_STATE_DRAFT', 'draft');
define('AF_CWF_STATE_UNDER_REVIEW', 'under_review');
define('AF_CWF_STATE_NEEDS_REVISION', 'needs_revision');
define('AF_CWF_STATE_APPROVED', 'approved');
define('AF_CWF_STATE_ACCEPTED', 'accepted');
define('AF_CWF_STATE_TRANSFERRED', 'transferred');
define('AF_CWF_STATE_ARCHIVED', 'archived');

function af_characterworkflow_install(): bool
{
    af_cwf_ensure_schema();
    af_cwf_ensure_settings();
    if (function_exists('rebuild_settings')) {
        rebuild_settings();
    }
    require_once __DIR__.'/migrations/001_character_operations.php';
    return af_cwf_install_character_operations();
}

function af_characterworkflow_activate(): bool
{
    return af_characterworkflow_install();
}

function af_characterworkflow_upgrade(): bool
{
    return af_characterworkflow_install();
}

function af_characterworkflow_init(): void
{
    global $plugins;

    if (is_object($plugins)) {
        $plugins->add_hook('misc_start', 'af_cwf_legacy_competencies_misc');
        $plugins->add_hook('misc_start', 'af_cwf_specialization_change_misc');
        // These are the moderation boundaries at which an application stops
        // being active.  Hard-delete fires before the thread disappears;
        // soft-delete/unapprove are the forum's reject/cancel operations.
        $plugins->add_hook('class_moderation_delete_thread_start', 'af_cwf_application_thread_released');
        $plugins->add_hook('class_moderation_soft_delete_threads', 'af_cwf_application_threads_released');
        $plugins->add_hook('class_moderation_unapprove_threads', 'af_cwf_application_threads_released');
        // Cover direct PostDataHandler deletion used by integrations outside
        // MyBB's Moderation class. The release operation is idempotent.
        $plugins->add_hook('datahandler_post_delete_thread', 'af_cwf_application_thread_deleted');
    }
}

function af_cwf_cmp_label(string $key): string
{
    global $lang;
    $name = 'af_cwf_cmp_'.$key;
    if (isset($lang->{$name})) return (string)$lang->{$name};
    static $languages;
    $languages ??= (require __DIR__.'/manifest.php')['lang'];
    $locale = ($lang->language ?? '') === 'russian' ? 'russian' : 'english';
    return $languages[$locale]['front'][$name] ?? $languages[$locale]['front']['af_cwf_cmp_operation_retry'];
}

function af_cwf_legacy_competencies_misc(): void
{
    global $mybb;
    if ($mybb->get_input('action') !== 'af_cwf_legacy_competencies_write') return;
    if (!function_exists('af_charactersheets_require_modules') || !function_exists('af_atf_json_response')) {
        error_no_permission();
        return;
    }
    af_charactersheets_require_modules(['starting_competencies']);
    require_once __DIR__.'/modules/legacy_competencies_frontend.php';
    af_cwf_cmp_write_request();
}

function af_cwf_specialization_change_url(int $tid, bool $staff = false): string
{
    global $mybb;
    return rtrim($mybb->settings['bburl'],'/').'/misc.php?action=af_cwf_specialization_change&tid='.$tid.($staff ? '&review=1' : '');
}

function af_cwf_specialization_change_misc(): void
{
    global $mybb;
    if ($mybb->get_input('action') !== 'af_cwf_specialization_change') return;
    if (!function_exists('af_charactersheets_require_modules') || !af_is_addon_enabled('charactersheets')) {
        error_no_permission();
        return;
    }
    af_charactersheets_require_modules(['specializations','combat_snapshot','frontend']);
    require_once __DIR__.'/modules/specialization_changes_frontend.php';
    if (!AF_CWF_LegacyCompetencies::enabled()) {
        error_no_permission();
        return;
    }
    af_cwf_specialization_change_page($mybb->get_input('tid',MyBB::INPUT_INT),$mybb->get_input('review',MyBB::INPUT_INT) === 1);
}

function af_characterworkflow_uninstall(): void
{
    global $db;
    if (!is_object($db)) {
        return;
    }

    $db->delete_query('settings', "name IN (
        'af_characterworkflow_enabled',
        'af_characterworkflow_pending_forums',
        'af_characterworkflow_target_forums',
        'af_characterworkflow_transfer_group_ids',
        'af_characterworkflow_greeting_mode',
        'af_characterworkflow_canon_source_policy',
        'af_characterworkflow_original_source_policy'
    )");
    $db->delete_query('settinggroups', "name='af_characterworkflow'");
    if (function_exists('rebuild_settings')) {
        rebuild_settings();
    }
}

/** Check only when a workflow consumer needs the owner. Schema writes stay in install/upgrade. */
function af_cwf_schema_ready(): bool
{
    global $db;
    static $ready = null;
    if ($ready === null) {
        $ready = is_object($db) && $db->table_exists(AF_CWF_TABLE)
            && $db->field_exists('wanted_id', AF_CWF_TABLE)
            && $db->field_exists('source_fid', AF_CWF_TABLE);
    }
    return $ready;
}

function af_cwf_ensure_schema(): void
{
    global $db;

    if (!is_object($db)) { return; }
    if ($db->table_exists(AF_CWF_TABLE)) {
        $addedWantedColumn = false;
        if (!$db->field_exists('wanted_id', AF_CWF_TABLE)) {
            $db->add_column(AF_CWF_TABLE, 'wanted_id', 'INT UNSIGNED DEFAULT NULL AFTER greeting_post_id');
            $addedWantedColumn = true;
        }
        // Keep the migration idempotent for installations where the column was
        // added manually or an earlier migration stopped before creating its key.
        $missingWantedIndex = method_exists($db, 'index_exists')
            && !$db->index_exists(AF_CWF_TABLE, 'wanted_id');
        if ($addedWantedColumn || $missingWantedIndex) {
            $db->write_query('ALTER TABLE '.TABLE_PREFIX.AF_CWF_TABLE.' ADD KEY wanted_id (wanted_id)');
        }
        if (!$db->field_exists('source_fid', AF_CWF_TABLE)) {
            $db->add_column(AF_CWF_TABLE, 'source_fid', 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER state');
        }
        return;
    }

    $db->write_query("\n        CREATE TABLE " . TABLE_PREFIX . AF_CWF_TABLE . " (\n          tid INT UNSIGNED NOT NULL,\n          state VARCHAR(32) NOT NULL DEFAULT 'draft',\n          source_fid INT UNSIGNED NOT NULL DEFAULT 0,\n          kb_entry_id INT UNSIGNED DEFAULT NULL,\n          sheet_id INT UNSIGNED DEFAULT NULL,\n          sheet_slug VARCHAR(190) DEFAULT NULL,\n          greeting_post_id INT UNSIGNED DEFAULT NULL,\n          wanted_id INT UNSIGNED DEFAULT NULL,\n          reviewed_by INT UNSIGNED DEFAULT NULL,\n          accepted_by_uid INT UNSIGNED DEFAULT NULL,\n          transferred_by_uid INT UNSIGNED DEFAULT NULL,\n          accepted_at INT UNSIGNED NOT NULL DEFAULT 0,\n          transferred_at INT UNSIGNED NOT NULL DEFAULT 0,\n          revision_requested_at INT UNSIGNED NOT NULL DEFAULT 0,\n          updated_at INT UNSIGNED NOT NULL DEFAULT 0,\n          PRIMARY KEY (tid),\n          KEY state (state),\n          KEY kb_entry_id (kb_entry_id),\n          KEY sheet_id (sheet_id),\n          KEY greeting_post_id (greeting_post_id),\n          KEY wanted_id (wanted_id)\n        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n    ");
}

function af_cwf_preload_rows(array $tids): void
{
    global $db;
    if (!is_object($db) || !$db->table_exists(AF_CWF_TABLE)) return;
    $rows =& $GLOBALS['af_cwf_rows'];
    if (!is_array($rows)) $rows = [];
    $missing = array_values(array_filter(array_unique(array_map('intval', $tids)), static fn(int $tid): bool => $tid > 0 && !array_key_exists($tid, $rows)));
    if (!$missing) return;
    foreach ($missing as $tid) $rows[$tid] = [];
    $query = $db->simple_select(AF_CWF_TABLE, '*', 'tid IN (' . implode(',', $missing) . ')');
    while ($row = $db->fetch_array($query)) $rows[(int)$row['tid']] = $row;
}
function af_cwf_get_row(int $tid): array
{
    if ($tid <= 0) return [];
    if (array_key_exists($tid, (array)($GLOBALS['af_cwf_rows'] ?? []))) return $GLOBALS['af_cwf_rows'][$tid];
    af_cwf_preload_rows([$tid]);
    return (array)($GLOBALS['af_cwf_rows'][$tid] ?? []);
}

function af_cwf_upsert_row(int $tid, array $data): void
{
    global $db;

    if ($tid <= 0 || !af_cwf_schema_ready()) {
        return;
    }

    $defaults = [
        'state' => 'draft',
        'source_fid' => 0,
        'kb_entry_id' => null,
        'sheet_id' => null,
        'sheet_slug' => null,
        'greeting_post_id' => null,
        'wanted_id' => null,
        'reviewed_by' => null,
        'accepted_by_uid' => null,
        'transferred_by_uid' => null,
        'accepted_at' => 0,
        'transferred_at' => 0,
        'revision_requested_at' => 0,
        'updated_at' => TIME_NOW,
    ];

    $row = af_cwf_get_row($tid);
    $payload = array_merge($defaults, $row ?: [], $data, ['tid' => $tid, 'updated_at' => TIME_NOW]);
    // A moderation write invalidates request contexts; styles and KB data are retained.
    unset($GLOBALS['af_cwf_rows'][$tid], $GLOBALS['af_cwf_active_application_cache'],
        $GLOBALS['af_apui_profile_element_keys'], $GLOBALS['af_adaptivethemeframework_author_data'],
        $GLOBALS['af_adaptivethemeframework_post_elements']);

    if ($row) {
        $db->update_query(AF_CWF_TABLE, af_cwf_db_escape_array($payload), 'tid=' . $tid);
        return;
    }

    $db->insert_query(AF_CWF_TABLE, af_cwf_db_escape_array($payload));
}

function af_cwf_load_lang(): void
{
    if (function_exists('af_load_addon_lang')) {
        af_load_addon_lang(AF_CWF_ID);
    }
}

function af_cwf_ensure_settings(): void
{
    global $lang;
    af_cwf_load_lang();

    $gid = af_cwf_ensure_group(
        'af_characterworkflow',
        $lang->af_characterworkflow_group ?? 'AF: CharacterWorkflow',
        $lang->af_characterworkflow_group_desc ?? 'Character application workflow orchestrator settings.'
    );

    af_cwf_ensure_setting($gid, 'af_characterworkflow_enabled', $lang->af_characterworkflow_enabled ?? 'Enable CharacterWorkflow', $lang->af_characterworkflow_enabled_desc ?? 'Enables workflow state table and moderation orchestration API.', 'yesno', '1', 1);
    af_cwf_ensure_setting($gid, 'af_characterworkflow_pending_forums', $lang->af_characterworkflow_pending_forums ?? 'Pending application forums', $lang->af_characterworkflow_pending_forums_desc ?? 'CSV forum IDs where applications are considered pending.', 'text', '', 2);
    af_cwf_ensure_setting($gid, 'af_characterworkflow_target_forums', $lang->af_characterworkflow_target_forums ?? 'Target accepted forum ids', $lang->af_characterworkflow_target_forums_desc ?? 'CSV forum IDs used as transfer target(s).', 'text', '', 3);
    af_cwf_ensure_setting($gid, 'af_characterworkflow_transfer_group_ids', $lang->af_characterworkflow_transfer_group_ids ?? 'Additional groups on transfer', $lang->af_characterworkflow_transfer_group_ids_desc ?? 'CSV group IDs to add into additional groups for the thread author after transfer.', 'text', '2', 4);
    af_cwf_ensure_setting($gid, 'af_characterworkflow_greeting_mode', $lang->af_characterworkflow_greeting_mode ?? 'Greeting behavior', $lang->af_characterworkflow_greeting_mode_desc ?? 'inherit = CharacterSheets logic, always = always attempt greeting post, never = do not post greeting.', "select\ninherit=Inherit CharacterSheets\nalways=Always post\nnever=Never post", 'inherit', 5);
    af_cwf_ensure_setting($gid, 'af_characterworkflow_canon_source_policy', $lang->af_characterworkflow_canon_source_policy ?? 'Canon source-of-truth policy', $lang->af_characterworkflow_canon_source_policy_desc ?? 'Defines policy for canon characters.', "select\nkb=KB only", 'kb', 6);
    af_cwf_ensure_setting($gid, 'af_characterworkflow_original_source_policy', $lang->af_characterworkflow_original_source_policy ?? 'Original source-of-truth policy', $lang->af_characterworkflow_original_source_policy_desc ?? 'Defines policy for original characters before/after KB creation.', "select\nthread_then_kb=Thread/ATF before KB, KB after create", 'thread_then_kb', 7);
}

function af_cwf_is_enabled(): bool
{
    global $mybb;
    return (!isset($mybb->settings['af_characterworkflow_enabled']) || !empty($mybb->settings['af_characterworkflow_enabled']))
        && af_cwf_schema_ready();
}

function af_cwf_csv_to_ids(string $csv): array
{
    $items = array_filter(array_map('trim', explode(',', $csv)), static function ($item) {
        return $item !== '';
    });
    $ids = array_map('intval', $items);
    return array_values(array_unique(array_filter($ids, static function ($id) {
        return $id > 0;
    })));
}

function af_cwf_get_target_forum_ids(): array
{
    global $mybb;
    $ids = af_cwf_csv_to_ids((string)($mybb->settings['af_characterworkflow_target_forums'] ?? ''));
    if (!empty($ids)) {
        return $ids;
    }
    $fallback = (int)($mybb->settings['af_charactersheets_accepted_forum'] ?? 0);
    return $fallback > 0 ? [$fallback] : [];
}

function af_cwf_get_pending_forum_ids(): array
{
    global $mybb;
    $ids = af_cwf_csv_to_ids((string)($mybb->settings['af_characterworkflow_pending_forums'] ?? ''));
    if (!empty($ids)) {
        return $ids;
    }

    // Compatibility fallback for legacy installations not migrated yet.
    return af_cwf_csv_to_ids((string)($mybb->settings['af_charactersheets_pending_forums'] ?? ''));
}

function af_cwf_is_pending_forum(int $fid): bool
{
    if ($fid <= 0) {
        return false;
    }
    return in_array($fid, af_cwf_get_pending_forum_ids(), true);
}

function af_cwf_is_allowed_forum(int $fid): bool
{
    if ($fid <= 0) {
        return false;
    }

    $allowedForumIds = array_values(array_unique(array_merge(
        af_cwf_get_pending_forum_ids(),
        af_cwf_get_target_forum_ids()
    )));
    return in_array($fid, $allowedForumIds, true);
}

/**
 * Resolve the live application which owns a user's character context.
 *
 * CharacterSheets' acceptance row is only a relation: it is never proof that
 * the application still exists.  This resolver deliberately joins it to the
 * live threads table and checks author and forum before exposing a tid to any
 * profile/postbit consumer. Pending and accepted application forums are both
 * valid. Results are request-cached, which also keeps postbit lookups to one
 * query per distinct author rather than one query per post.
 */
function af_characterworkflow_active_application_cache(): array
{
    if (!isset($GLOBALS['af_cwf_active_application_cache']) || !is_array($GLOBALS['af_cwf_active_application_cache'])) {
        $GLOBALS['af_cwf_active_application_cache'] = [];
    }
    return $GLOBALS['af_cwf_active_application_cache'];
}

function af_characterworkflow_preload_active_applications(array $uids): void
{
    global $db;

    $uids = array_values(array_unique(array_filter(array_map('intval', $uids))));
    if (!$uids || !is_object($db)) {
        return;
    }

    $cache =& $GLOBALS['af_cwf_active_application_cache'];
    if (!is_array($cache)) {
        $cache = [];
    }

    $missing = array_values(array_filter($uids, static fn(int $uid): bool => !array_key_exists($uid, $cache)));
    if (!$missing) {
        return;
    }
    foreach ($missing as $uid) {
        $cache[$uid] = null;
    }

    $relationTable = defined('AF_CS_TABLE') ? AF_CS_TABLE : 'af_charactersheets_accept';
    if (!$db->table_exists($relationTable)) {
        return;
    }

    $prefix = TABLE_PREFIX;
    $in = implode(',', $missing);
    $query = $db->write_query(
        "SELECT r.*, t.tid AS live_tid, t.uid AS thread_uid, t.fid, t.firstpost, t.subject
         FROM {$prefix}{$relationTable} r
         LEFT JOIN {$prefix}threads t ON t.tid=r.tid
         WHERE r.uid IN ({$in})
         ORDER BY r.uid ASC, r.tid DESC"
    );

    $allowedForums = array_values(array_unique(array_merge(
        af_cwf_get_pending_forum_ids(),
        af_cwf_get_target_forum_ids()
    )));

    while ($row = $db->fetch_array($query)) {
        $uid = (int)($row['uid'] ?? 0);
        if ($uid <= 0 || !array_key_exists($uid, $cache) || is_array($cache[$uid])) {
            continue;
        }
        $liveTid = (int)($row['live_tid'] ?? 0);
        if ($liveTid <= 0 || (int)($row['thread_uid'] ?? 0) !== $uid) {
            continue;
        }
        if (!in_array((int)($row['fid'] ?? 0), $allowedForums, true)) {
            continue;
        }

        $cache[$uid] = [
            'tid' => $liveTid,
            'uid' => $uid,
            'fid' => (int)$row['fid'],
            'pid' => (int)($row['firstpost'] ?? 0),
            'thread' => [
                'tid' => $liveTid,
                'uid' => (int)$row['thread_uid'],
                'fid' => (int)$row['fid'],
                'firstpost' => (int)($row['firstpost'] ?? 0),
                'subject' => (string)($row['subject'] ?? ''),
            ],
            'relation' => $row,
        ];
    }
}

/**
 * Resolve the live application which owns a user's character context.
 * Batch callers should preload all page authors first; the fallback keeps
 * non-list/profile callers compatible without changing the public API.
 */
function af_characterworkflow_resolve_active_application(int $uid): ?array
{
    if ($uid <= 0) {
        return null;
    }

    $cache =& $GLOBALS['af_cwf_active_application_cache'];
    if (!is_array($cache)) {
        $cache = [];
    }
    if (!array_key_exists($uid, $cache)) {
        af_characterworkflow_preload_active_applications([$uid]);
    }

    return is_array($cache[$uid] ?? null) ? $cache[$uid] : null;
}

function af_cwf_get_transfer_group_ids(): array
{
    global $mybb, $db;

    $configured = af_cwf_csv_to_ids((string)($mybb->settings['af_characterworkflow_transfer_group_ids'] ?? ''));
    if (empty($configured) || !is_object($db)) {
        return [];
    }

    $existing = [];
    $query = $db->simple_select('usergroups', 'gid', 'gid IN (' . implode(',', $configured) . ')');
    while ($row = $db->fetch_array($query)) {
        $existing[(int)$row['gid']] = true;
    }

    return array_values(array_filter($configured, static function ($gid) use ($existing) {
        return isset($existing[$gid]);
    }));
}


function af_cwf_forum_exists(int $fid): bool
{
    global $db;

    if ($fid <= 0 || !is_object($db)) {
        return false;
    }

    $forum = $db->fetch_array($db->simple_select('forums', 'fid,type', 'fid=' . $fid, ['limit' => 1]));
    if (!is_array($forum) || (int)($forum['fid'] ?? 0) <= 0) {
        return false;
    }

    return true;
}

function af_cwf_forum_exists_and_is_postable(int $fid): bool
{
    global $db;

    if ($fid <= 0 || !is_object($db)) {
        return false;
    }

    $forum = $db->fetch_array($db->simple_select('forums', 'fid,type', 'fid=' . $fid, ['limit' => 1]));
    return is_array($forum)
        && (int)($forum['fid'] ?? 0) > 0
        && (string)($forum['type'] ?? 'f') !== 'c';
}

function af_cwf_resolve_transfer_target_forum_id(int $currentFid = 0): int
{
    $targetForumIds = af_cwf_get_target_forum_ids();
    if (empty($targetForumIds)) {
        return 0;
    }

    if ($currentFid > 0 && in_array($currentFid, $targetForumIds, true) && af_cwf_forum_exists_and_is_postable($currentFid)) {
        return $currentFid;
    }

    foreach ($targetForumIds as $targetFid) {
        $candidate = (int)$targetFid;
        if ($candidate > 0 && af_cwf_forum_exists_and_is_postable($candidate)) {
            return $candidate;
        }
    }

    return 0;
}

function af_cwf_resolve_revision_forum_id(int $tid, array $thread = []): int
{
    if ($tid <= 0) {
        return 0;
    }

    $workflow = af_cwf_get_row($tid);
    $sourceFid = (int)($workflow['source_fid'] ?? 0);
    $pendingForumIds = af_cwf_get_pending_forum_ids();
    $currentFid = (int)($thread['fid'] ?? 0);
    if ($sourceFid > 0
        && $sourceFid !== $currentFid
        && in_array($sourceFid, $pendingForumIds, true)
        && af_cwf_forum_exists_and_is_postable($sourceFid)) {
        return $sourceFid;
    }

    foreach ($pendingForumIds as $pendingFid) {
        $pendingFid = (int)$pendingFid;
        if ($pendingFid > 0 && $pendingFid !== $currentFid && af_cwf_forum_exists_and_is_postable($pendingFid)) {
            return $pendingFid;
        }
    }

    return 0;
}

function af_cwf_detect_character_kind(int $tid, int $uid, array $acceptRow = []): string
{
    if (!function_exists('af_charactersheets_resolve_character_kb_entry')) {
        return 'original';
    }
    $source = af_charactersheets_resolve_character_kb_entry($tid, $uid, $acceptRow);
    $profile = (array)(($source['payload'] ?? [])['profile'] ?? []);
    $category = trim((string)($profile['category'] ?? ''));
    if ($category === 'canons') {
        return 'canon';
    }
    return 'original';
}

function af_cwf_get_context(int $tid, array $thread = [], array $acceptRow = []): array
{
    if (!af_cwf_schema_ready()) return [];
    global $db;
    if ($tid <= 0) {
        return [];
    }
    if (empty($thread) && is_object($db)) {
        $thread = (array)$db->fetch_array($db->simple_select('threads', '*', 'tid=' . $tid, ['limit' => 1]));
    }
    if (empty($acceptRow) && function_exists('af_charactersheets_get_accept_row')) {
        $acceptRow = af_charactersheets_get_accept_row($tid);
    }
    $uid = (int)($thread['uid'] ?? ($acceptRow['uid'] ?? 0));
    $workflow = af_cwf_get_row($tid);
    $workflowState = (string)($workflow['state'] ?? '');
    $workflowAccepted = in_array($workflowState, [AF_CWF_STATE_APPROVED, AF_CWF_STATE_TRANSFERRED, AF_CWF_STATE_ACCEPTED], true)
        || (int)($workflow['accepted_at'] ?? 0) > 0
        || (int)($workflow['transferred_at'] ?? 0) > 0;
    $legacyAccepted = function_exists('af_charactersheets_is_accepted') ? af_charactersheets_is_accepted($tid) : false;
    $wasAccepted = $workflowAccepted || $legacyAccepted;
    $linkedKb = af_cwf_has_linked_kb_character($tid, $acceptRow);
    $kbLinked = !empty($linkedKb['ok']);
    $sheetExists = function_exists('af_charactersheets_resolve_existing_sheet_for_thread')
        ? !empty(af_charactersheets_resolve_existing_sheet_for_thread($tid, $uid, $acceptRow))
        : ((int)($workflow['sheet_id'] ?? 0) > 0);
    $kind = af_cwf_detect_character_kind($tid, $uid, $acceptRow);

    return [
        'tid' => $tid,
        'thread' => $thread,
        'accept' => $acceptRow,
        'workflow' => $workflow,
        'uid' => $uid,
        'fid' => (int)($thread['fid'] ?? 0),
        'state' => $workflowState,
        'was_accepted' => $wasAccepted,
        'workflow_accepted' => $workflowAccepted,
        'legacy_accepted' => $legacyAccepted,
        'is_pending_forum' => af_cwf_is_pending_forum((int)($thread['fid'] ?? 0)),
        'is_target_forum' => in_array((int)($thread['fid'] ?? 0), af_cwf_get_target_forum_ids(), true),
        'is_allowed_forum' => af_cwf_is_allowed_forum((int)($thread['fid'] ?? 0)),
        'kb_linked' => $kbLinked,
        'sheet_exists' => $sheetExists,
        'character_kind' => $kind,
    ];
}

/**
 * Return the one active Character explicitly linked to an application.
 *
 * This is the shared UI/backend condition.  Name matching is deliberately not
 * supported: after an explicit link exists it is the immutable identity.
 */
function af_cwf_has_linked_kb_character(int $tid, array $acceptRow = []): array
{
    global $db;

    $missing = ['ok' => false, 'entry_id' => 0, 'entry' => [], 'source' => 'none'];
    if ($tid <= 0 || !is_object($db) || !$db->table_exists('af_kb_entries')) {
        return $missing;
    }
    if (empty($acceptRow) && function_exists('af_charactersheets_get_accept_row')) {
        $acceptRow = af_charactersheets_get_accept_row($tid);
    }

    $workflow = af_cwf_get_row($tid);
    $candidates = [
        'workflow.kb_entry_id' => (int)($workflow['kb_entry_id'] ?? 0),
        'accept.kb_entry_id' => (int)($acceptRow['kb_entry_id'] ?? 0),
    ];
    foreach ($candidates as $source => $entryId) {
        if ($entryId <= 0) {
            continue;
        }
        $entry = (array)$db->fetch_array($db->simple_select(
            'af_kb_entries', '*', 'id=' . $entryId . " AND type='character' AND active=1", ['limit' => 1]
        ));
        if (!empty($entry['id'])) {
            return ['ok' => true, 'entry_id' => $entryId, 'entry' => $entry, 'source' => $source];
        }
    }

    // Legacy exact link. This is intentionally by source_tid, never by name or uid.
    $query = $db->simple_select('af_kb_entries', '*', "type='character' AND active=1", [
        'order_by' => 'updated_at', 'order_dir' => 'DESC', 'limit' => 200,
    ]);
    while ($entry = $db->fetch_array($query)) {
        if (!is_array($entry)) {
            continue;
        }
        $contract = function_exists('af_charactersheets_extract_character_contract_payload')
            ? af_charactersheets_extract_character_contract_payload($entry)
            : (function_exists('af_kb_extract_character_contract') ? af_kb_extract_character_contract($entry) : []);
        $meta = (array)($contract['meta'] ?? []);
        if ((int)($meta['source_tid'] ?? 0) === $tid) {
            return ['ok' => true, 'entry_id' => (int)$entry['id'], 'entry' => $entry, 'source' => 'character_meta.source_tid'];
        }
    }

    return $missing;
}

function af_cwf_can_accept(int $tid, array $thread = [], array $acceptRow = []): bool
{
    $ctx = af_cwf_get_context($tid, $thread, $acceptRow);
    if (empty($ctx['is_pending_forum'])) {
        return false;
    }

    $state = (string)($ctx['state'] ?? '');
    // A return for revision can be accepted again. Other pending applications
    // remain actionable unless they are already approved or explicitly archived.
    return !in_array($state, [AF_CWF_STATE_APPROVED, AF_CWF_STATE_ARCHIVED], true);
}

function af_cwf_can_transfer(int $tid, array $thread = [], array $acceptRow = []): bool
{
    $ctx = af_cwf_get_context($tid, $thread, $acceptRow);
    return !empty($ctx['was_accepted'])
        && empty($ctx['is_target_forum'])
        && !in_array((string)($ctx['state'] ?? ''), [AF_CWF_STATE_NEEDS_REVISION, AF_CWF_STATE_ARCHIVED], true);
}

function af_cwf_can_create_sheet(int $tid, array $thread = [], array $acceptRow = []): bool
{
    $ctx = af_cwf_get_context($tid, $thread, $acceptRow);
    return !empty($ctx['is_allowed_forum']) && empty($ctx['sheet_exists']);
}

function af_cwf_can_create_kb(int $tid, array $thread = [], array $acceptRow = []): bool
{
    $ctx = af_cwf_get_context($tid, $thread, $acceptRow);
    // A persisted KB id is an immutable source link. CREATE is forbidden even
    // when a malformed/deleted source can no longer be classified as a canon.
    if (!empty($ctx['kb_linked'])) {
        return false;
    }
    return !empty($ctx['is_allowed_forum']) && empty($ctx['kb_linked']);
}

function af_cwf_can_sync_kb(int $tid, array $thread = [], array $acceptRow = []): bool
{
    $ctx = af_cwf_get_context($tid, $thread, $acceptRow);
    return !empty($ctx['is_allowed_forum']) && !empty($ctx['kb_linked']);
}

/** Resolve and validate an application's immutable source_kb_id. */
function af_cwf_validate_source_kb(int $tid, array $thread = [], array $acceptRow = []): array
{
    global $db;

    $linked = af_cwf_has_linked_kb_character($tid, $acceptRow);
    $sourceKbId = (int)($linked['entry_id'] ?? 0);
    if (empty($linked['ok'])) {
        return ['ok' => false, 'reason' => 'source_kb_id_missing', 'source_kb_id' => $sourceKbId];
    }
    $entry = (array)$linked['entry'];
    if (empty($entry)) {
        return ['ok' => false, 'reason' => 'source_kb_invalid', 'source_kb_id' => $sourceKbId];
    }
    $contract = function_exists('af_kb_extract_character_contract') ? af_kb_extract_character_contract($entry) : [];
    $profile = (array)($contract['profile'] ?? []);
    $meta = (array)($contract['meta'] ?? []);
    if (trim((string)($profile['category'] ?? '')) !== 'canons') {
        return ['ok' => false, 'reason' => 'source_kb_not_canon', 'source_kb_id' => $sourceKbId];
    }
    $expectedMechanic = function_exists('af_atf_character_active_mechanic') ? af_atf_character_active_mechanic() : '';
    $actualMechanic = trim((string)($meta['mechanic'] ?? ''));
    if ($expectedMechanic !== '' && $actualMechanic !== '' && $expectedMechanic !== $actualMechanic) {
        return ['ok' => false, 'reason' => 'source_kb_mechanic_mismatch', 'source_kb_id' => $sourceKbId];
    }
    $activeTid = (int)($meta['active_application_tid'] ?? 0);
    if ($activeTid > 0 && $activeTid !== $tid) {
        $other = af_cwf_get_row($activeTid);
        if (!empty($other) && (string)($other['state'] ?? '') !== AF_CWF_STATE_ARCHIVED) {
            return ['ok' => false, 'reason' => 'source_kb_already_claimed', 'source_kb_id' => $sourceKbId];
        }
    }
    return ['ok' => true, 'entry' => $entry, 'contract' => $contract, 'source_kb_id' => $sourceKbId];
}

function af_cwf_can_request_revision(int $tid, array $thread = [], array $acceptRow = []): bool
{
    $ctx = af_cwf_get_context($tid, $thread, $acceptRow);
    return !empty($ctx['was_accepted']) && !empty($ctx['is_target_forum']);
}

function af_cwf_accept_character_application(int $tid, int $actorUid, array $context = []): array
{
    if (!af_cwf_schema_ready()) return ['ok'=>false, 'code'=>'AF_CWF_SCHEMA_NOT_READY'];
    global $db;

    $thread = is_array($context['thread'] ?? null) ? (array)$context['thread'] : [];
    if (empty($thread) && is_object($db)) {
        $thread = (array)$db->fetch_array($db->simple_select('threads', '*', 'tid=' . $tid, ['limit' => 1]));
    }
    $acceptedPid = (int)($context['accepted_pid'] ?? 0);

    $update = [
        'state' => AF_CWF_STATE_APPROVED,
        'accepted_by_uid' => $actorUid > 0 ? $actorUid : null,
        'reviewed_by' => $actorUid > 0 ? $actorUid : null,
        'accepted_at' => TIME_NOW,
    ];

    if ($acceptedPid > 0) {
        $update['greeting_post_id'] = $acceptedPid;
    }

    if (!empty($thread)) {
        $tid = (int)($thread['tid'] ?? $tid);
        $sourceFid = (int)($thread['fid'] ?? 0);
        if ($sourceFid > 0 && af_cwf_is_pending_forum($sourceFid)) {
            $update['source_fid'] = $sourceFid;
        }
    }

    af_cwf_upsert_row($tid, $update);
    af_cwf_assign_transfer_groups((int)($thread['uid'] ?? 0));
    $workflow = af_cwf_get_row($tid);
    if (!empty($workflow['wanted_id']) && function_exists('af_wanted_application_accepted')) {
        af_wanted_application_accepted((int)$workflow['wanted_id'], $tid, (int)($thread['uid'] ?? 0));
    }

    return ['ok' => true, 'state' => AF_CWF_STATE_APPROVED, 'tid' => $tid];
}

/**
 * Release the Wanted record linked to an application that was rejected,
 * cancelled, or deleted. Ordinary applications deliberately remain no-ops.
 */
function af_cwf_release_character_application(int $tid, array $context = []): bool
{
    global $db;

    if ($tid <= 0) {
        return false;
    }

    $workflow = af_cwf_get_row($tid);
    $wantedId = (int)($workflow['wanted_id'] ?? 0);
    if ($wantedId <= 0 || !function_exists('af_wanted_application_released')) {
        return false;
    }

    $applicantUid = (int)($context['applicant_uid'] ?? 0);
    if ($applicantUid <= 0 && is_object($db)) {
        $thread = (array)$db->fetch_array($db->simple_select('threads', 'uid', 'tid=' . $tid, ['limit' => 1]));
        $applicantUid = (int)($thread['uid'] ?? 0);
    }

    return af_wanted_application_released($wantedId, $tid, $applicantUid);
}

/** MyBB hard-delete hook (one thread id). */
function af_cwf_application_thread_released($tid): void
{
    af_cwf_release_character_application((int)$tid);
}

/** MyBB bulk reject/soft-delete hooks (an array of thread ids). */
function af_cwf_application_threads_released($tids): void
{
    foreach ((array)$tids as $tid) {
        af_cwf_release_character_application((int)$tid);
    }
}

/** PostDataHandler delete hook used by non-moderation deletion paths. */
function af_cwf_application_thread_deleted($handler): void
{
    $tid = (int)($handler->data['tid'] ?? $handler->tid ?? 0);
    $uid = (int)($handler->data['uid'] ?? 0);
    af_cwf_release_character_application($tid, ['applicant_uid' => $uid]);
}

function af_cwf_create_acceptance_greeting_post(int $tid, array $thread = [], int $actorUid = 0): int
{
    if (!af_cwf_schema_ready()) return 0;
    global $db, $mybb, $session;

    if ($tid <= 0 || !is_object($db)) {
        return 0;
    }

    if (empty($thread)) {
        $thread = (array)$db->fetch_array($db->simple_select('threads', '*', 'tid=' . $tid, ['limit' => 1]));
    }
    if (empty($thread)) {
        return 0;
    }

    $mode = (string)($mybb->settings['af_characterworkflow_greeting_mode'] ?? 'inherit');
    if ($mode === 'never') {
        return 0;
    }

    if (!function_exists('af_charactersheets_build_accept_message')) {
        return 0;
    }

    $message = trim((string)af_charactersheets_build_accept_message($thread));
    if ($message === '') {
        return 0;
    }

    require_once MYBB_ROOT . 'inc/datahandlers/post.php';
    $posthandler = new PostDataHandler('insert');
    $posthandler->action = 'reply';

    $post_data = [
        'tid' => (int)($thread['tid'] ?? $tid),
        'fid' => (int)($thread['fid'] ?? 0),
        'subject' => 'Re: ' . (string)($thread['subject'] ?? ''),
        'uid' => $actorUid > 0 ? $actorUid : (int)($mybb->user['uid'] ?? 0),
        'username' => (string)($mybb->user['username'] ?? ''),
        'message' => $message,
        'ipaddress' => $session->ipaddress ?? '',
        'longipaddress' => $session->packedip ?? '',
        'options' => [
            'signature' => 0,
            'disablesmilies' => 0,
            'subscriptionmethod' => 0,
        ],
    ];

    $posthandler->set_data($post_data);
    if (!$posthandler->validate_post()) {
        return 0;
    }

    $postinfo = $posthandler->insert_post();
    return (int)($postinfo['pid'] ?? 0);
}

function af_cwf_transfer_character_application(int $tid, int $actorUid, array $context = []): array
{
    if (!af_cwf_schema_ready()) return ['ok'=>false, 'code'=>'AF_CWF_SCHEMA_NOT_READY'];
    global $db;

    $thread = is_array($context['thread'] ?? null) ? (array)$context['thread'] : [];
    if (empty($thread) && is_object($db)) {
        $thread = (array)$db->fetch_array($db->simple_select('threads', '*', 'tid=' . $tid, ['limit' => 1]));
    }

    $update = [
        'state' => AF_CWF_STATE_TRANSFERRED,
        'transferred_by_uid' => $actorUid > 0 ? $actorUid : null,
        'transferred_at' => TIME_NOW,
    ];

    $sourceFid = (int)($thread['fid'] ?? 0);
    if ($sourceFid > 0 && af_cwf_is_pending_forum($sourceFid)) {
        $update['source_fid'] = $sourceFid;
    }

    $targetFid = (int)($context['target_fid'] ?? 0);
    if ($targetFid > 0) {
        $update['state'] = AF_CWF_STATE_ACCEPTED;
    }

    af_cwf_upsert_row($tid, $update);
    af_cwf_assign_transfer_groups((int)($thread['uid'] ?? 0));
    $workflow = af_cwf_get_row($tid);
    if (!empty($workflow['wanted_id']) && function_exists('af_wanted_application_accepted')) {
        af_wanted_application_accepted((int)$workflow['wanted_id'], $tid, (int)($thread['uid'] ?? 0));
    }

    return ['ok' => true, 'state' => $update['state'], 'tid' => $tid];
}

function af_cwf_mark_needs_revision(int $tid, int $actorUid): void
{
    af_cwf_upsert_row($tid, [
        'state' => AF_CWF_STATE_NEEDS_REVISION,
        'reviewed_by' => $actorUid > 0 ? $actorUid : null,
        'revision_requested_at' => TIME_NOW,
    ]);
}

function af_cwf_bind_kb_entry(int $tid, int $entryId, int $actorUid = 0): void
{
    $current = af_cwf_get_row($tid);
    if ((int)($current['kb_entry_id'] ?? 0) > 0 && (int)($current['kb_entry_id'] ?? 0) !== $entryId) {
        return;
    }
    $update = [
        'kb_entry_id' => $entryId > 0 ? $entryId : null,
        'reviewed_by' => $actorUid > 0 ? $actorUid : null,
    ];
    if (empty($current['state']) || in_array((string)$current['state'], [AF_CWF_STATE_DRAFT, AF_CWF_STATE_UNDER_REVIEW], true)) {
        $update['state'] = AF_CWF_STATE_UNDER_REVIEW;
    }
    af_cwf_upsert_row($tid, $update);
}

function af_cwf_bind_sheet(int $tid, int $sheetId, string $sheetSlug, int $actorUid = 0): void
{
    if (!function_exists('af_charactersheets_get_sheet_by_id')) {
        return;
    }
    $sheet = af_charactersheets_get_sheet_by_id($sheetId);
    if ((int)($sheet['tid'] ?? 0) !== $tid || (string)($sheet['slug'] ?? '') !== $sheetSlug) {
        return;
    }
    unset($GLOBALS['af_cwf_rows'][$tid]);
    $current = af_cwf_get_row($tid);
    $previousId = (int)($current['sheet_id'] ?? 0);
    if ($previousId > 0 && $previousId !== $sheetId) {
        $previous = af_charactersheets_get_sheet_by_id($previousId);
        if ((int)($previous['tid'] ?? 0) === $tid) {
            return;
        }
    }
    $update = [
        'sheet_id' => $sheetId > 0 ? $sheetId : null,
        'sheet_slug' => trim($sheetSlug) !== '' ? trim($sheetSlug) : null,
        'reviewed_by' => $actorUid > 0 ? $actorUid : null,
    ];
    if (empty($current['state']) || in_array((string)$current['state'], [AF_CWF_STATE_DRAFT, AF_CWF_STATE_UNDER_REVIEW], true)) {
        $update['state'] = AF_CWF_STATE_UNDER_REVIEW;
    }
    af_cwf_upsert_row($tid, $update);
}

function af_cwf_assign_transfer_groups(int $uid): void
{
    global $db;
    if ($uid <= 0 || !is_object($db)) {
        return;
    }
    $groups = af_cwf_get_transfer_group_ids();
    if (empty($groups)) {
        return;
    }

    $user = (array)$db->fetch_array($db->simple_select('users', 'uid,additionalgroups', 'uid=' . $uid, ['limit' => 1]));
    if (empty($user)) {
        return;
    }

    $existingAdditional = af_cwf_csv_to_ids((string)($user['additionalgroups'] ?? ''));
    $mergedAdditional = array_values(array_unique(array_merge($existingAdditional, $groups)));

    if ($mergedAdditional === $existingAdditional) {
        return;
    }

    $payload = ['additionalgroups' => implode(',', $mergedAdditional)];
    $db->update_query('users', af_cwf_db_escape_array($payload), 'uid=' . $uid);
}

function af_cwf_ensure_group(string $name, string $title, string $desc): int
{
    global $db;
    $q = $db->simple_select('settinggroups', 'gid', "name='" . $db->escape_string($name) . "'", ['limit' => 1]);
    $gid = (int)$db->fetch_field($q, 'gid');
    if ($gid > 0) {
        return $gid;
    }
    $max = (int)$db->fetch_field($db->simple_select('settinggroups', 'MAX(disporder) AS m'), 'm');
    $db->insert_query('settinggroups', [
        'name' => $db->escape_string($name),
        'title' => $db->escape_string($title),
        'description' => $db->escape_string($desc),
        'disporder' => $max + 1,
        'isdefault' => 0,
    ]);
    return (int)$db->insert_id();
}

function af_cwf_ensure_setting(int $gid, string $name, string $title, string $desc, string $type, string $value, int $order): void
{
    global $db;
    $sid = (int)$db->fetch_field($db->simple_select('settings', 'sid', "name='" . $db->escape_string($name) . "'", ['limit' => 1]), 'sid');
    $row = [
        'name' => $db->escape_string($name),
        'title' => $db->escape_string($title),
        'description' => $db->escape_string($desc),
        'optionscode' => $db->escape_string($type),
        'disporder' => $order,
        'gid' => $gid,
    ];
    if ($sid > 0) {
        $db->update_query('settings', $row, 'sid=' . $sid);
        return;
    }
    $row['value'] = $db->escape_string($value);
    $db->insert_query('settings', $row);
}

function af_cwf_db_escape_array(array $data): array
{
    global $db;
    $out = [];
    foreach ($data as $k => $v) {
        if ($v === null) {
            $out[$k] = '';
            continue;
        }
        if (is_bool($v)) {
            $out[$k] = $v ? 1 : 0;
            continue;
        }
        if (is_int($v) || is_float($v)) {
            $out[$k] = $v;
            continue;
        }
        $out[$k] = $db->escape_string((string)$v);
    }
    return $out;
}
