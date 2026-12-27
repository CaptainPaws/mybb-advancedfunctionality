<?php
/**
 * AF Addon: Adaptive Theme Framework.
 *
 * This file deliberately owns composition only.  Templates decide where a slot
 * is rendered; providers never need to patch a template or know its DOM.
 */

if (!defined('IN_MYBB')) {
    die('No direct access');
}
if (!defined('AF_ADDONS')) {
    die('AdvancedFunctionality core required');
}

// Public requests may read the installed Studio schema. Only ACP and the task install/use the catalog.
if (!defined('ATF_STUDIO_SCHEMA_ENABLED')) define('ATF_STUDIO_SCHEMA_ENABLED', true);
if ((defined('IN_ADMINCP') || defined('IN_TASK')) && !defined('ATF_CATALOG_SCHEMA_ENABLED')) {
    define('ATF_CATALOG_SCHEMA_ENABLED', true);
}

function af_atf_surface_attributes(string $id): string
{
    if (!af_atf_visual_api_enabled()) return '';
    require_once __DIR__.'/src/Components/VisualContract.php';
    return \ATF\Components\VisualContract::attributes($id);
}

require_once __DIR__ . '/ownership.php';
require_once __DIR__ . '/page-shell.php';
require_once __DIR__ . '/frames.php';
require_once __DIR__ . '/forum-style.php';
require_once __DIR__ . '/preset-library.php';
require_once __DIR__ . '/background-library.php';
require_once __DIR__ . '/config-libraries.php';
require_once __DIR__ . '/config-migration.php';
require_once __DIR__ . '/forum-images.php';
require_once dirname(__DIR__, 2).'/forum-header.php';
af_forum_header_require('adaptivethemeframework/header-settings.php');
require_once __DIR__ . '/index-surface.php';
require_once __DIR__ . '/postbit-signature.php';
require_once __DIR__ . '/avatar-editor.php';

define('AF_ADAPTIVETHEMEFRAMEWORK_ID', 'adaptivethemeframework');
define('AF_ADAPTIVETHEMEFRAMEWORK_BASE', AF_ADDONS . AF_ADAPTIVETHEMEFRAMEWORK_ID . '/');
define('AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME', 'af_adaptivethemeframework_template_ownership');
define('AF_PRESENTATION_PREFERENCES_TABLE_NAME', 'af_presentation_preferences');
define('AF_ADAPTIVETHEMEFRAMEWORK_VERSION', '0.49.47');

if (defined('IN_ADMINCP') || defined('IN_TASK')) {
    require_once __DIR__.'/src/Components/VisualContract.php';
    \ATF\Components\VisualContract::registerStudio();
}

/** Load activation compatibility callbacks declared by enabled AF addons. */
function af_adaptivethemeframework_discover_compatibility_providers(): void
{
    if (!function_exists('af_discover_addons')) {
        return;
    }
    global $mybb;
    foreach (af_discover_addons() as $manifest) {
        $id = strtolower(trim((string)($manifest['id'] ?? '')));
        $providers = $manifest['compatibility_providers'] ?? [];
        $provider = is_array($providers) ? ($providers[AF_ADAPTIVETHEMEFRAMEWORK_ID] ?? null) : null;
        $callback = is_string($provider)
            ? $provider
            : (is_array($provider) ? (string)($provider['callback'] ?? '') : '');
        $loadWhenDisabled = is_array($provider) && !empty($provider['load_when_disabled']);
        if ($id === '' || $callback === '') {
            continue;
        }
        $enabled = function_exists('af_is_addon_enabled')
            ? af_is_addon_enabled($id)
            : (string)($mybb->settings['af_' . $id . '_enabled'] ?? '0') === '1';
        if (!$enabled && !$loadWhenDisabled) {
            continue;
        }
        $bootstrap = (string)($manifest['bootstrap'] ?? '');
        if ($bootstrap !== '' && is_file($bootstrap)) {
            require_once $bootstrap;
        }
        if (is_callable($callback)) {
            $callback();
        }
    }
}

/**
 * Register a narrowly scoped compatibility normalizer.
 *
 * A normalizer receives the template name and current bytes. It must return
 * null when it cannot make an exact, attributable transformation, or an array
 * containing normalized_content, owner, source and transformation_type.
 * ATF deliberately does not inspect or clean third-party markup itself.
 */
function af_adaptivethemeframework_register_compatibility_normalizer(string $identity, callable $normalizer, string $diagnosticPrefix = 'normalizer'): bool
{
    $identity = strtolower(trim($identity));
    if (!preg_match('~^[a-z][a-z0-9_.:-]*$~', $identity)
        || isset($GLOBALS['af_adaptivethemeframework_compatibility_normalizers'][$identity])) {
        return false;
    }
    $GLOBALS['af_adaptivethemeframework_compatibility_normalizers'][$identity] = $normalizer;
    $GLOBALS['af_adaptivethemeframework_compatibility_normalizer_prefixes'][$identity]
        = preg_match('~^[a-z][a-z0-9_]*$~', $diagnosticPrefix) ? $diagnosticPrefix : 'normalizer';
    return true;
}

/** @return array<string, string>|null */
function af_adaptivethemeframework_normalize_compatible_template(string $templateName, string $current): ?array
{
    af_adaptivethemeframework_discover_compatibility_providers();
    // Providers may load earlier than ATF during an enable request. Import
    // their declarations now, without knowing which addons supplied them.
    foreach (($GLOBALS['af_adaptivethemeframework_pending_compatibility_normalizers'] ?? []) as $identity => $normalizer) {
        if (is_callable($normalizer)) {
            $prefix = (string)($GLOBALS['af_adaptivethemeframework_pending_compatibility_normalizer_prefixes'][$identity] ?? 'normalizer');
            af_adaptivethemeframework_register_compatibility_normalizer((string)$identity, $normalizer, $prefix);
        }
    }
    unset($GLOBALS['af_adaptivethemeframework_pending_compatibility_normalizers']);
    unset($GLOBALS['af_adaptivethemeframework_pending_compatibility_normalizer_prefixes']);

    $normalizers = $GLOBALS['af_adaptivethemeframework_compatibility_normalizers'] ?? [];
    $trace = [
        'template' => $templateName,
        'normalizers' => array_keys($normalizers),
        'normalizer_count' => count($normalizers),
        'calls' => [],
    ];
    foreach ($normalizers as $identity => $normalizer) {
        $result = $normalizer($templateName, $current);
        $call = [
            'identity' => (string)$identity,
            'diagnostic_prefix' => (string)($GLOBALS['af_adaptivethemeframework_compatibility_normalizer_prefixes'][$identity] ?? 'normalizer'),
            'called' => true,
            'returned' => is_array($result) ? 'normalized_content' : 'null',
        ];
        if (is_array($result) && array_key_exists('normalized_content', $result)) {
            $call['changed'] = (string)$result['normalized_content'] !== $current;
            $call['normalized_checksum'] = af_adaptivethemeframework_checksum((string)$result['normalized_content']);
            if (isset($result['diagnostic']) && is_array($result['diagnostic'])) {
                $call += $result['diagnostic'];
            }
        }
        $trace['calls'][] = $call;
        if (!is_array($result)
            || !array_key_exists('normalized_content', $result)
            || trim((string)($result['owner'] ?? '')) === ''
            || trim((string)($result['source'] ?? '')) === ''
            || trim((string)($result['transformation_type'] ?? '')) === '') {
            continue;
        }
        $normalized = (string)$result['normalized_content'];
        // A provider cannot claim compatibility without changing any bytes.
        if ($normalized === $current) {
            continue;
        }
        $result['normalized_content'] = $normalized;
        $GLOBALS['af_adaptivethemeframework_normalizer_diagnostic'] = $trace;
        return $result;
    }
    $GLOBALS['af_adaptivethemeframework_normalizer_diagnostic'] = $trace;
    return null;
}

/** Render body-free evidence collected while compatibility normalization ran. */
function af_adaptivethemeframework_normalizer_diagnostic(string $seed, string $current, ?array $compatibility): string
{
    $trace = $GLOBALS['af_adaptivethemeframework_normalizer_diagnostic'] ?? [];
    $lines = [
        'template=' . (string)($trace['template'] ?? ''),
        'normalizers=' . implode(',', (array)($trace['normalizers'] ?? [])),
        'normalizer_count=' . (int)($trace['normalizer_count'] ?? 0),
    ];
    foreach ((array)($trace['calls'] ?? []) as $call) {
        $prefix = (string)($call['diagnostic_prefix'] ?? 'normalizer') . '_';
        $lines[] = $prefix . 'called=yes';
        $lines[] = $prefix . 'returned=' . (string)($call['returned'] ?? 'null');
        if (array_key_exists('changed', $call)) $lines[] = $prefix . 'changed=' . ($call['changed'] ? 'yes' : 'no');
        foreach (['start_marker_count', 'end_marker_count', 'marker_count', 'variable_count', 'backup_match', 'known_checksum_match', 'legacy_disable_match', 'normalized_checksum'] as $field) {
            if (array_key_exists($field, $call)) $lines[] = $field . '=' . $call[$field];
        }
    }
    $normalized = $compatibility === null ? $current : (string)$compatibility['normalized_content'];
    $matchesExactSeed = hash_equals(af_adaptivethemeframework_checksum($seed), af_adaptivethemeframework_checksum($current));
    $matchesCanonicalSeed = hash_equals(
        af_adaptivethemeframework_canonical_template_checksum($seed),
        af_adaptivethemeframework_canonical_template_checksum($current)
    );
    $matchesCompatibleSeed = $compatibility !== null && hash_equals(
        af_adaptivethemeframework_checksum($seed),
        af_adaptivethemeframework_checksum($normalized)
    );
    $matchesCanonicalCompatibleSeed = $compatibility !== null && hash_equals(
        af_adaptivethemeframework_canonical_template_checksum($seed),
        af_adaptivethemeframework_canonical_template_checksum($normalized)
    );
    $limit = min(strlen($normalized), strlen($seed));
    $offset = $limit;
    for ($i = 0; $i < $limit; $i++) { if ($normalized[$i] !== $seed[$i]) { $offset = $i; break; } }
    $lines[] = 'matches_exact_seed=' . ($matchesExactSeed ? 'yes' : 'no');
    $lines[] = 'matches_canonical_seed=' . ($matchesCanonicalSeed ? 'yes' : 'no');
    $lines[] = 'matches_compatible_seed=' . ($matchesCompatibleSeed ? 'yes' : 'no');
    $lines[] = 'matches_canonical_compatible_seed=' . ($matchesCanonicalCompatibleSeed ? 'yes' : 'no');
    $matchesCompatibleBoundaryNewlineSeed = $compatibility !== null
        && af_adaptivethemeframework_matches_compatible_boundary_newline($seed, $normalized);
    $lines[] = 'matches_compatible_boundary_newline_seed=' . ($matchesCompatibleBoundaryNewlineSeed ? 'yes' : 'no');
    $matchesLegacyComposeCleanupSeed = af_adaptivethemeframework_matches_legacy_compose_cleanup(
        (string)($trace['template'] ?? ''),
        $seed,
        $current
    );
    $lines[] = 'matches_legacy_compose_cleanup_seed=' . ($matchesLegacyComposeCleanupSeed ? 'yes' : 'no');
    // Retain the original field for consumers of the existing diagnostic.
    $lines[] = 'matches_seed=' . (($matchesCompatibleSeed || ($compatibility === null && $matchesExactSeed)) ? 'yes' : 'no');
    if (!$matchesCompatibleSeed && !($compatibility === null && $matchesExactSeed)) {
        $lines[] = 'length_current=' . strlen($current);
        $lines[] = 'length_seed=' . strlen($seed);
        $lines[] = 'first_differing_offset=' . $offset;
        $lines[] = af_adaptivethemeframework_byte_diff_diagnostic($current, $seed);
    }
    return implode("\n", $lines);
}

function af_atf_visual_api_enabled(): bool
{
    if (defined('ATF_VISUAL_API_ENABLED')) return ATF_VISUAL_API_ENABLED === true;
    if (defined('IN_ADMINCP')) return false;
    require_once __DIR__.'/src/Runtime/Panel.php';
    return \ATF\Runtime\Panel::configured();
}

function af_adaptivethemeframework_init(): void
{
    global $plugins;
    $GLOBALS['af_theme_switcher_preference_providers']['adaptivethemeframework'] = 'af_adaptivethemeframework_render_theme_preferences';
    af_adaptivethemeframework_register_thread_providers();
    af_adaptivethemeframework_register_post_providers();
    af_adaptivethemeframework_register_profile_providers();
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'usercp.php') af_adaptivethemeframework_ucp_seed_navigation();
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'modcp.php') af_adaptivethemeframework_modcp_seed_navigation();
    $isPrivateRoute = defined('THIS_SCRIPT') && THIS_SCRIPT === 'private.php';
    if ($isPrivateRoute) {
        af_adaptivethemeframework_register_pm_providers();
    }
    if (is_object($plugins) && method_exists($plugins, 'add_hook')) {
        $plugins->add_hook('pre_output_page', 'af_adaptivethemeframework_mark_page', 100);
        $plugins->add_hook('pre_output_page', 'af_atf_visual_document_assets', 110);
        $plugins->add_hook('index_start', 'af_adaptivethemeframework_resolve_index_preferences', 100);
        $plugins->add_hook('index_start', 'af_adaptivethemeframework_prepare_index_forumbits', 110);
        $plugins->add_hook('index_end', 'af_adaptivethemeframework_compose_index', 100);
        $plugins->add_hook('misc_start', 'af_adaptivethemeframework_save_presentation_preference', 10);
        // MyBB has finished deriving every forumdisplay value at this point.
        // Compose provider slots here rather than teaching providers about the
        // topic-card DOM or patching their legacy template variables.
        $plugins->add_hook('forumdisplay_thread_end', 'af_adaptivethemeframework_compose_thread_card', 100);
        $plugins->add_hook('forumdisplay_end', 'af_adaptivethemeframework_compose_forumdisplay', 100);
        $plugins->add_hook('showthread_end', 'af_adaptivethemeframework_compose_showthread', 100);
        // Capture the unrendered message before MyBB's parser replaces it with
        // HTML. The late composer below can then expose a truthful text count.
        $plugins->add_hook('postbit_prev', 'af_adaptivethemeframework_capture_post_text_count', 1);
        foreach (['postbit', 'postbit_prev', 'postbit_pm'] as $hook) {
            $plugins->add_hook($hook, 'af_adaptivethemeframework_preload_postbit_data', 5);
        }
        if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'showthread.php') {
            $plugins->add_hook('postbit', 'af_adaptivethemeframework_restore_first_post_template', 1);
            $plugins->add_hook('postbit', 'af_adaptivethemeframework_select_first_post_template', PHP_INT_MAX);
            $plugins->add_hook('showthread_linear', 'af_adaptivethemeframework_restore_first_post_template', 1);
            $plugins->add_hook('showthread_linear', 'af_adaptivethemeframework_pin_first_post', 10);
            $plugins->add_hook('showthread_threaded', 'af_adaptivethemeframework_restore_first_post_template', 1);
        }
        $plugins->add_hook('postbit', 'af_adaptivethemeframework_compose_postbit', 1000);
        $plugins->add_hook('postbit_prev', 'af_adaptivethemeframework_compose_postbit', 1000);
        $plugins->add_hook('postbit_pm', 'af_adaptivethemeframework_compose_postbit', 1000);
        // Run after profile addons have produced their permission-filtered
        // values. The ATF-owned template consumes only these composed slots.
        $plugins->add_hook('member_profile_end', 'af_adaptivethemeframework_compose_profile', 1000);
        // Core remains the stock member-list data/action/pagination owner. The
        // late row hook only normalizes presentation values and materializes
        // the same public slots used by the AAS DTO renderer.
        $plugins->add_hook('memberlist_end', 'af_adaptivethemeframework_compose_stock_userlist_page', 1000);
        $plugins->add_hook('memberlist_user', 'af_adaptivethemeframework_compose_stock_user_card', 1000);
        if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'modcp.php') {
            // Core has already built its permission-filtered forum counters at
            // this hook. ATF consumes that state; it never authorizes a route.
            $plugins->add_hook('modcp_start', 'af_adaptivethemeframework_compose_modcp_shell', 1000);
        }
        if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'usercp.php') {
            // Contextual subscription confirmations have no dedicated end
            // hook, so prepare their navigation before core evaluates them.
            $plugins->add_hook('usercp_start', 'af_adaptivethemeframework_compose_ucp_profile_surface', 1000);
            $plugins->add_hook('usercp_avatar_end', 'af_atf_avatar_editor_prepare', 1200);
            $plugins->add_hook('usercp_do_avatar_start', 'af_atf_avatar_native_guard', 15);
            $plugins->add_hook('usercp_do_avatar_start', 'af_avatar_primary_compat', 20);
            $plugins->add_hook('usercp_do_avatar_end', 'af_avatar_native_saved', 1000);
            // Each migrated form keeps native core values and processing while
            // adopting the shared navigation context at its final display hook.
            $plugins->add_hook('usercp_end', 'af_adaptivethemeframework_compose_ucp_overview', 1000);
            foreach ([
                'usercp_profile_end', 'usercp_avatar_end', 'usercp_editsig_end',
                'usercp_options_end', 'usercp_password', 'usercp_email', 'usercp_changename_end',
                'usercp_editlists_end', 'usercp_usergroups_end',
                'usercp_subscriptions_end', 'usercp_forumsubscriptions_end',
                'usercp_drafts_end', 'usercp_attachments_end',
            ] as $hook) {
                $plugins->add_hook($hook, 'af_adaptivethemeframework_compose_ucp_profile_surface', 1000);
            }
        }
        if ($isPrivateRoute) {
            // PM rows expose their display participant only while their bit is
            // evaluated.  Tiny uid markers retain that decision and this late
            // pass resolves every distinct participant in one query.
            $plugins->add_hook('pre_output_page', 'af_adaptivethemeframework_render_pm_avatars', 90);
            // Each hook runs after its surface has prepared the native values,
            // but before its legacy private_* parent template is evaluated.
            foreach ([
                'private_end', 'private_results_end', 'private_advanced_search',
                'private_send_end', 'private_read_end', 'private_tracking_end',
                'private_folders_end', 'private_empty_end', 'private_export_end',
            ] as $hook) {
                $plugins->add_hook($hook, 'af_adaptivethemeframework_compose_pm_workspace', 1000);
            }
        }
    }
}

/** Create reusable per-user presentation storage without changing MyBB users. */
function af_adaptivethemeframework_ensure_preferences_schema(): bool
{
    global $db;
    if (!is_object($db) || $db->table_exists(AF_PRESENTATION_PREFERENCES_TABLE_NAME)) return true;
    $collation = $db->build_create_table_collation();
    $db->write_query('CREATE TABLE IF NOT EXISTS '.TABLE_PREFIX.AF_PRESENTATION_PREFERENCES_TABLE_NAME." (
        uid int unsigned NOT NULL, preference_key varchar(64) NOT NULL DEFAULT '',
        preference_value varchar(255) NOT NULL DEFAULT '', updated_at int unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY (uid, preference_key), KEY preference_key (preference_key)
    ) ENGINE=InnoDB{$collation}");
    return true;
}

/** Read-only readiness, checked lazily once when preferences are used. */
function af_adaptivethemeframework_preferences_available(): bool
{
    static $available = null;
    if ($available !== null) return $available;
    $db = $GLOBALS['db'] ?? null;
    $available = is_object($db) && $db->table_exists(AF_PRESENTATION_PREFERENCES_TABLE_NAME);
    if (!$available) {
        $GLOBALS['af_adaptivethemeframework_diagnostics']['preferences_schema_missing'] = true;
        error_log('[ATF] preferences schema missing; using defaults. Run install/activate/upgrade.');
    }
    return $available;
}

/** Read-only policy for presentation providers. No effect on ownership or underlying game state. */
function af_atf_viewer_policy(): ?array
{
    if (defined('IN_ADMINCP') || !defined('ATF_STUDIO_SCHEMA_ENABLED') || ATF_STUDIO_SCHEMA_ENABLED !== true) return null;
    require_once __DIR__.'/src/Runtime/Panel.php';
    if (!\ATF\Runtime\Panel::configured()) return null;
    if (\ATF\Runtime\Safety::mode() !== 'normal') return ['hidePersonal'=>true,'motion'=>'minimal'];
    global $mybb;
    if (empty($mybb->user['uid'])) {
        $motion = $mybb->cookies['atf_motion'] ?? '';
        return ['hidePersonal'=>($mybb->cookies['atf_hide_personal'] ?? '') === '1',
            'motion'=>in_array($motion, ['full','moderate','minimal'], true) ? $motion : 'moderate'];
    }
    $saved = af_adaptivethemeframework_presentation_preferences();
    return ['hidePersonal'=>$saved['atf_hide_personal'] ?? false,'motion'=>$saved['atf_motion'] ?? 'moderate'];
}

function af_adaptivethemeframework_presentation_preferences(): array
{
    global $db, $mybb;
    $isIndex = defined('THIS_SCRIPT') && THIS_SCRIPT === 'index.php';
    $defaults = ['forum_layout'=>$isIndex ? 'grid' : 'full', 'postbit_sidebar_hidden'=>false, 'forum_style'=>['accent'=>'', 'background'=>''], 'visual_family'=>''];
    $uid = (int)($mybb->user['uid'] ?? 0);
    if ($uid <= 0) {
        $raw = $mybb->cookies['atf_visual_family'] ?? '';
        if (is_string($raw) && preg_match('/^[a-z][a-z0-9_-]{0,47}$/D', $raw)) $defaults['visual_family'] = $raw;
        return $defaults;
    }
    if (!af_adaptivethemeframework_preferences_available()) return $defaults;
    if (isset($GLOBALS['atf_presentation_preferences'][$uid])) return $GLOBALS['atf_presentation_preferences'][$uid];
    $query = $db->simple_select(AF_PRESENTATION_PREFERENCES_TABLE_NAME, 'preference_key, preference_value',
        "uid='{$uid}' AND preference_key IN ('forum_layout','postbit_sidebar_hidden','forum_style','visual_family','atf_motion','atf_hide_personal')");
    while ($row = $db->fetch_array($query)) {
        if ($row['preference_key'] === 'forum_layout' && in_array($row['preference_value'], ['full','grid'], true)) $defaults['forum_layout'] = $row['preference_value'];
        if ($row['preference_key'] === 'postbit_sidebar_hidden') $defaults['postbit_sidebar_hidden'] = $row['preference_value'] === '1';
        if ($row['preference_key'] === 'forum_style') $defaults['forum_style'] = af_atf_style_decode($row['preference_value']);
        if ($row['preference_key'] === 'atf_motion' && in_array($row['preference_value'], ['full','moderate','minimal'], true)) {
            $defaults['atf_motion'] = $row['preference_value'];
        }
        if ($row['preference_key'] === 'atf_hide_personal') $defaults['atf_hide_personal'] = $row['preference_value'] === '1';
        if ($row['preference_key'] === 'visual_family') $defaults['visual_family'] = (string)$row['preference_value'];
    }
    return $GLOBALS['atf_presentation_preferences'][$uid] = $defaults;
}
function af_adaptivethemeframework_forum_layout(): string
{
    return af_adaptivethemeframework_presentation_preferences()['forum_layout'];
}

/** Resolve the validated state before the owned index template is rendered. */
function af_adaptivethemeframework_resolve_index_preferences(): void
{
    $GLOBALS['atf_forum_layout'] = af_adaptivethemeframework_forum_layout();
}

/** Owner-delivered client preferences: guests never call the account endpoint. */
function af_adaptivethemeframework_preferences_asset(bool $early = false): string
{
    global $mybb;
    $base = rtrim((string)($mybb->settings['bburl'] ?? ''), '/');
    $src = $base.'/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/presentation-preferences.js?v='.(string)filemtime(__DIR__.'/assets/presentation-preferences.js').'&atf='.rawurlencode(AF_ADAPTIVETHEMEFRAMEWORK_VERSION);
    $style = '';
    if ($early) {
        $policy = af_atf_style_policy();
        $config = [
            'state' => af_adaptivethemeframework_presentation_preferences()['forum_style'],
            'defaults' => $policy['defaults'],
            'accents' => array_keys($policy['accents']),
            'backgrounds' => array_keys($policy['backgrounds']),
            'english' => $policy['english'],
        ];
        $family = [
            'policy'=>af_atf_viewer_policy(),
            'selected'=>af_adaptivethemeframework_presentation_preferences()['visual_family'],
            'active'=>af_atf_active_visual_family(), 'default'=>af_atf_default_visual_family(),
            'choices'=>array_map(static fn(array $profile): string => $profile['label'], af_atf_ready_visual_families()),
            'endpoint'=>$base.'/misc.php?action=atf_presentation_preference',
            'preview'=>af_atf_visual_family_live_preview(),
            'unavailable'=>af_atf_header_lang('visual_family_unavailable'),
            'failure'=>af_atf_header_lang('visual_family_save_failed'),
        ];
        if (empty($mybb->user['uid'])) {
            $family['migratePreferences'] = defined('ATF_GUEST_PREFERENCE_MIGRATION') && ATF_GUEST_PREFERENCE_MIGRATION === true;
            $family['hasCookie'] = isset($mybb->cookies['atf_visual_family']);
            $family['cookie'] = [
                'name'=>(string)($mybb->settings['cookieprefix'] ?? '').'atf_visual_family',
                'path'=>(string)($mybb->settings['cookiepath'] ?? '/'),
                'domain'=>(string)($mybb->settings['cookiedomain'] ?? ''),
                'secure'=>!empty($mybb->settings['cookiesecureflag']),
            ];
        }
        $style = ' data-atf-forum-style-config="'.htmlspecialchars_uni(json_encode($config)).'"'
            .' data-atf-family-config="'.htmlspecialchars_uni(json_encode($family)).'"';
    }
    return '<script src="'.htmlspecialchars($src, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" data-atf-preferences-uid="'.(int)($GLOBALS['mybb']->user['uid'] ?? 0).'" data-atf-preferences-layout="'.af_adaptivethemeframework_forum_layout().'" data-atf-preferences-sidebar="'.(af_adaptivethemeframework_presentation_preferences()['postbit_sidebar_hidden'] ? 'hidden' : 'visible').'"'.($early ? ' data-atf-preferences-bootstrap'.$style : ' defer').'></script>';
}

function af_adaptivethemeframework_render_theme_preferences(array $item = []): string
{
    global $lang, $mybb;
    $lang->load('advancedfunctionality_adaptivethemeframework');
    $layout = af_adaptivethemeframework_forum_layout();
    $label = htmlspecialchars_uni((string)($lang->atf_forum_layout ?? 'Отображение форумов'));
    $full = htmlspecialchars_uni((string)($lang->atf_forum_layout_full ?? 'По ширине'));
    $grid = htmlspecialchars_uni((string)($lang->atf_forum_layout_grid ?? 'Сетка'));
    $hidden = af_adaptivethemeframework_presentation_preferences()['postbit_sidebar_hidden'];
    return '<form class="atf-theme-preferences" data-atf-layout-preferences method="post" action="misc.php?action=atf_presentation_preference">'
        .'<input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni((string)$mybb->post_code).'">'
        .'<fieldset class="atf-forum-layout"><legend>'.$label.'</legend><div class="atf-forum-layout-options">'
        .'<label class="atf-forum-layout-option"><input type="radio" name="forum_layout" value="full"'.($layout === 'full' ? ' checked' : '').'><span><i class="fa-solid fa-bars" aria-hidden="true"></i>'.$full.'</span></label>'
        .'<label class="atf-forum-layout-option"><input type="radio" name="forum_layout" value="grid"'.($layout === 'grid' ? ' checked' : '').'><span><i class="fa-solid fa-table-cells-large" aria-hidden="true"></i>'.$grid.'</span></label></div></fieldset>'
        .'<label class="atf-sidebar-preference"><span>Показать боковой постбит</span><input type="checkbox" name="postbit_sidebar_visible" value="1"'.(!$hidden ? ' checked' : '').'><span class="atf-preference-switch" aria-hidden="true"></span></label>'
        .'<p role="status" aria-live="polite"></p></form>'.af_adaptivethemeframework_preferences_asset();
}

/** AJAX boundary saves one allow-listed presentation preference at a time. */
function af_adaptivethemeframework_presentation_save_request(string $key): array
{
    global $db, $mybb;
    if ($mybb->request_method !== 'post') return [405, ['error'=>'Требуется POST.']];
    $uid = (int)($mybb->user['uid'] ?? 0);
    if (!verify_post_check($mybb->get_input('my_post_key'), true)) return [403, ['error'=>'Сессия устарела. Обновите страницу.']];
    if ($key === 'appearance') {
        require_once __DIR__.'/src/Runtime/Panel.php';
        return \ATF\Runtime\Panel::save($mybb, $uid);
    }
    if ($uid <= 0) return [403, ['error'=>'Войдите в аккаунт.']];
    if (!in_array($key, ['postbit_sidebar_hidden','forum_layout','forum_style','visual_family'], true)) return [422, ['error'=>'Недопустимая настройка.']];
    if (in_array($key,['forum_style','visual_family'],true) && af_atf_appearance_runtime_configured()) {
        return [409, ['saved'=>false]];
    }
    $value = $mybb->get_input($key);
    if ($key === 'visual_family') {
        af_load_addon_lang('adaptivethemeframework', false);
        if (!is_string($mybb->input[$key] ?? null) || ($value !== '' && !isset(af_atf_ready_visual_families()[$value]))) {
            return [422, ['error'=>af_atf_header_lang('visual_family_unavailable')]];
        }
        $state = $value;
    } elseif ($key === 'forum_style') {
        $policy = af_atf_style_policy();
        if (!$policy['accents'] && count($policy['backgrounds']) <= 1) return [403, ['error'=>'Редактор стиля недоступен.']];
        $state = strlen($value) <= 255 ? af_atf_style_decode($value, true) : null;
        if ($state === null) return [422, ['error'=>'Недопустимые настройки оформления.']];
        $value = json_encode($state);
    } else {
        if (!in_array($value, $key === 'forum_layout' ? ['full','grid'] : ['0','1'], true)) return [422, ['error'=>'Недопустимое значение настройки.']];
        $state = $key === 'forum_layout' ? $value : $value === '1';
    }
    if (!af_adaptivethemeframework_preferences_available()) return [503, ['error'=>'Хранилище настроек недоступно. Выполните upgrade ATF.']];
    try {
        $result = $db->replace_query(AF_PRESENTATION_PREFERENCES_TABLE_NAME, ['uid'=>$uid, 'preference_key'=>$key, 'preference_value'=>$db->escape_string($value), 'updated_at'=>TIME_NOW]);
        if ($result === false) throw new RuntimeException('Preference write failed');
    } catch (Throwable $error) {
        error_log('[ATF] presentation preference save failed');
        return [500, ['error'=>'Не удалось сохранить настройку. Повторите попытку.']];
    }
    unset($GLOBALS['atf_presentation_preferences'][$uid]);
    if ($key === 'visual_family') unset($GLOBALS['af_atf_active_family']);
    require_once __DIR__.'/src/Runtime/Events.php';
    \ATF\Runtime\Events::notify('preferences.changed', ['uid'=>$uid,'preference'=>$key]);
    return [200, [$key=>$state]];
}

function af_adaptivethemeframework_sidebar_save_request(): array
{
    return af_adaptivethemeframework_presentation_save_request('postbit_sidebar_hidden');
}

/** Persist only the submitted, allow-listed preference for registered users. */
function af_adaptivethemeframework_save_presentation_preference(): void
{
    global $db, $mybb;
    if ($mybb->get_input('action') === 'atf_studio_script') {
        require_once __DIR__.'/src/Runtime/ScriptAssets.php';
        \ATF\Runtime\ScriptAssets::respond($db,$mybb);
    }
    if ($mybb->get_input('action') === 'atf_studio_asset') {
        require_once __DIR__.'/src/Runtime/PublicAssets.php';
        \ATF\Runtime\PublicAssets::respond($db,$mybb->get_input('file'),$mybb->request_method);
    }
    if ($mybb->get_input('action') === 'atf_family_preview') af_atf_family_preview_request();
    if ($mybb->get_input('action') === 'atf_appearance_structure') {
        require_once __DIR__.'/src/Runtime/Panel.php';
        try {
            $result = \ATF\Runtime\Panel::previewStructure($mybb);
        } catch (\Throwable $error) {
            $result = [];
        }
        http_response_code($result ? 200 : 403);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        echo json_encode($result, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    if ($mybb->get_input('action') !== 'atf_presentation_preference') return;
    if ($mybb->get_input('preference_key') !== '') {
        [$status, $body] = af_adaptivethemeframework_presentation_save_request((string)$mybb->get_input('preference_key'));
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        exit;
    }
    if (empty($mybb->user['uid'])) error_no_permission();
    verify_post_check($mybb->get_input('my_post_key'));
    $value = (string)$mybb->get_input('forum_layout');
    if (!in_array($value, ['full', 'grid'], true)) $value = 'full';
    if (!af_adaptivethemeframework_preferences_available()) { redirect('index.php'); return; }
    $row = ['uid' => (int)$mybb->user['uid'], 'preference_key' => 'forum_layout',
        'preference_value' => $db->escape_string($value), 'updated_at' => TIME_NOW];
    $db->replace_query(AF_PRESENTATION_PREFERENCES_TABLE_NAME, $row);
    unset($GLOBALS['atf_presentation_preferences'][(int)$mybb->user['uid']]);
    redirect('index.php');
}

/** URL used by every ATF user-card when its supplied avatar is absent/broken. */
function af_adaptivethemeframework_default_avatar_url(): string
{
    global $mybb, $theme;
    $fallback = (string)($mybb->settings['useravatar'] ?? 'images/default_avatar.png');
    $fallback = str_replace('{theme}', (string)($theme['imgdir'] ?? 'images'), $fallback);
    if (!preg_match('~^(?:https?:)?//|^data:|^/~i', $fallback)) {
        $fallback = rtrim((string)($mybb->settings['bburl'] ?? ''), '/') . '/' . ltrim($fallback, '/');
    }
    return $fallback;
}

/** Materialize page slots without wrapping empty provider output. */
function af_adaptivethemeframework_compose_stock_userlist_page(): void
{
    $context = ['surface' => 'stock_memberlist'];
    $GLOBALS['atf_userlist_before_list'] = af_adaptivethemeframework_render_slot('userlist.before_list', $context);
    $GLOBALS['atf_userlist_after_list'] = af_adaptivethemeframework_render_slot('userlist.after_list', $context);
}

/** Preserve core-prepared row values and expose only explicit provider slots. */
function af_adaptivethemeframework_compose_stock_user_card(array &$user): void
{
    $uid = max(0, (int)($user['uid'] ?? 0));
    $context = ['surface' => 'stock_memberlist', 'uid' => $uid, 'user' => $user];
    $user['atf_meta'] = af_adaptivethemeframework_render_slot('userlist.card.meta', $context);
    $user['atf_actions'] = af_adaptivethemeframework_render_slot('userlist.card.actions', $context);
}

/** Compose navigation for every ATF-owned UCP workspace and contextual route. */
function af_adaptivethemeframework_compose_ucp_profile_surface(): void
{
    global $mybb, $lang;
    if (!defined('THIS_SCRIPT') || THIS_SCRIPT !== 'usercp.php' || !is_object($mybb)) {
        return;
    }
    $action = (string)($mybb->input['action'] ?? '');
    if (!in_array($action, ['profile', 'avatar', 'editsig', 'options', 'password', 'email', 'changename', 'editlists', 'usergroups', 'subscriptions', 'forumsubscriptions', 'drafts', 'attachments', 'addsubscription', 'removesubscription'], true)) {
        return;
    }
    $titles = [
        'profile' => 'edit_profile',
        'avatar' => 'change_avatar',
        'editsig' => 'edit_sig',
        'options' => 'edit_options',
        'password' => 'change_password',
        'email' => 'change_email',
        'changename' => 'change_username',
        'editlists' => 'edit_lists',
        'usergroups' => 'group_memberships',
        'subscriptions' => 'subscriptions',
        'forumsubscriptions' => 'forum_subscriptions',
        'drafts' => 'drafts',
        'attachments' => 'attachments_manager',
        'addsubscription' => 'subscribe_to_thread',
        'removesubscription' => ((string)($mybb->input['type'] ?? '') === 'forum' ? 'unsubscribe_from_forum' : 'unsubscribe_from_thread'),
    ];
    $titleKey = $titles[$action];
    $context = af_adaptivethemeframework_ucp_context([
        'route' => 'usercp.php',
        'action' => $action,
        'uid' => (int)($mybb->user['uid'] ?? 0),
        'title' => is_object($lang) ? (string)($lang->{$titleKey} ?? '') : '',
    ], []);
    $GLOBALS['atf_ucp_global_navigation'] = $context['global_navigation'];
    $GLOBALS['atf_ucp_local_navigation'] = $context['local_navigation'];
    $GLOBALS['atf_ucp_context'] = $context;
    if ($action === 'editsig') {
        $GLOBALS['atf_ucp_section_title'] = htmlspecialchars_uni($context['title']);
        $content = af_adaptivethemeframework_render_slot('ucp.content', $context);
        if ($content !== '') {
            foreach (af_adaptivethemeframework_components_for_slot('ucp.content', $context) as $component) {
                if (isset($component['section_title'])) {
                    $GLOBALS['atf_ucp_section_title'] = htmlspecialchars_uni((string)$component['section_title']);
                    break;
                }
            }
        } else {
            $content = af_adaptivethemeframework_ucp_signature_native();
        }
        $GLOBALS['atf_ucp_section_content'] = $content;
    }
}

/** Native content fallback for the section slot; ATF alone owns the outer UserCP template. */
function af_adaptivethemeframework_ucp_signature_native(): string
{
    global $mybb, $lang, $signature, $sig, $smilieinserter, $codebuttons;
    ob_start();
    require AF_ADAPTIVETHEMEFRAMEWORK_BASE . 'templates/components/usercp_editsig_native.php';
    return ob_get_clean();
}

/**
 * Resolve all PM-card avatar markers with one user lookup for the whole page.
 *
 * MyBB's $tofromuid already implements the inbox/sent/draft and multiple-
 * recipient display contract. A zero marker therefore deliberately means the
 * neutral fallback and never becomes a link to an unrelated account.
 */
function af_adaptivethemeframework_render_pm_avatars(string &$page): string
{
    global $db, $lang;

    if (strpos($page, '<atf-pm-avatar ') === false) {
        return $page;
    }

    preg_match_all('~<atf-pm-avatar data-uid="(\d+)"></atf-pm-avatar>~', $page, $matches);
    $uids = array_values(array_unique(array_filter(array_map('intval', $matches[1] ?? []))));
    $users = [];
    if ($uids && is_object($db)) {
        $query = $db->simple_select(
            'users',
            'uid, username, avatar, avatartype',
            'uid IN (' . implode(',', $uids) . ')'
        );
        while ($user = $db->fetch_array($query)) {
            $users[(int)$user['uid']] = $user;
        }
    }

    if (!function_exists('af_avatar_render')) {
        $avatarService = AF_ADDONS . 'advancedposteravatar/advancedposteravatar.php';
        if (is_file($avatarService)) {
            require_once $avatarService;
        }
    }
    $fallbackName = is_object($lang) ? (string)($lang->guest ?? 'Guest') : 'Guest';

    $page = preg_replace_callback(
        '~<atf-pm-avatar data-uid="(\d+)"></atf-pm-avatar>~',
        static function(array $match) use ($users, $fallbackName): string {
            if (!function_exists('af_avatar_render')) {
                return '';
            }
            $uid = (int)$match[1];
            $user = $users[$uid] ?? ['uid' => 0, 'username' => $fallbackName];
            return af_avatar_render($user, 'post', [
                'img_class' => 'atf-pm-card__avatar-image',
                'decorative' => true,
                // The letter-avatar enhancer is not loaded on private.php;
                // use the same renderer's static default-image branch.
                'allow_letter' => false,
            ]);
        },
        $page
    );

    return $page;
}

/**
 * Build the closed context shared by this and future UCP surfaces.
 *
 * Native fragments have already passed through MyBB's permissions, escaping,
 * and plugin hooks. They are transported here, not reconstructed by ATF.
 */
function af_adaptivethemeframework_ucp_context(array $state, array $values): array
{
    $route = af_adaptivethemeframework_ucp_route_context([
        'script' => (string)($state['route'] ?? 'usercp.php'),
        'action' => (string)($state['action'] ?? ''),
        'type' => (string)($state['type'] ?? ''),
        'tid' => (int)($state['tid'] ?? 0),
        'fid' => (int)($state['fid'] ?? 0),
    ]);
    $navigation = af_adaptivethemeframework_ucp_navigation($route);
    $base = [
        'route' => $route,
        'uid' => max(0, (int)($state['uid'] ?? 0)),
        'global_navigation' => '',
        'local_navigation' => '',
        'active_key' => (string)$navigation['current'],
        'title' => (string)($state['title'] ?? ''),
        'notices' => '',
        'content' => array_intersect_key($values, array_flip([
            'avatar', 'username', 'posts', 'posts_day', 'reputation', 'email',
            'regdate', 'usergroup', 'referral_info', 'latest_subscribed',
            'latest_threads', 'latest_warnings', 'user_notepad',
        ])),
        'actions' => '',
    ];
    // Render navigation against the same bounded context providers receive.
    $base['global_navigation'] = af_adaptivethemeframework_render_slot('ucp.global_navigation', $base);
    $base['local_navigation'] = af_adaptivethemeframework_render_slot('ucp.local_navigation', $base);
    $base['notices'] = af_adaptivethemeframework_render_slot('ucp.notice', $base);
    $base['actions'] = af_adaptivethemeframework_render_slot('ucp.actions', $base);
    return $base;
}

/** Materialize the Overview shell slots without exposing $GLOBALS to providers. */
function af_adaptivethemeframework_compose_ucp_overview(): void
{
    global $mybb, $lang;
    if (!defined('THIS_SCRIPT') || THIS_SCRIPT !== 'usercp.php'
        || !is_object($mybb) || (string)($mybb->input['action'] ?? '') !== '') {
        return;
    }
    $names = [
        'avatar', 'username', 'reputation', 'regdate', 'usergroup',
        'referral_info', 'latest_subscribed', 'latest_threads',
        'latest_warnings', 'user_notepad',
    ];
    $values = [];
    foreach ($names as $name) {
        $values[$name] = (string)($GLOBALS[$name] ?? '');
    }
    $values['posts'] = (string)($mybb->user['posts'] ?? '');
    $values['posts_day'] = is_object($lang) ? (string)($lang->posts_day ?? '') : '';
    $values['email'] = (string)($mybb->user['email'] ?? '');

    $context = af_adaptivethemeframework_ucp_context([
        'route' => 'usercp.php',
        'action' => '',
        'uid' => (int)($mybb->user['uid'] ?? 0),
        'title' => is_object($lang) ? (string)($lang->account_summary ?? '') : '',
    ], $values);
    $GLOBALS['atf_ucp_global_navigation'] = $context['global_navigation'];
    $GLOBALS['atf_ucp_local_navigation'] = $context['local_navigation'];
    $GLOBALS['atf_ucp_notices'] = $context['notices'];
    $GLOBALS['atf_ucp_actions'] = $context['actions'];
    $GLOBALS['atf_ucp_before_content'] = af_adaptivethemeframework_render_slot('ucp.before_content', $context);
    $GLOBALS['atf_ucp_content'] = af_adaptivethemeframework_render_slot('ucp.content', $context);
    $GLOBALS['atf_ucp_after_content'] = af_adaptivethemeframework_render_slot('ucp.after_content', $context);
    $GLOBALS['atf_ucp_context'] = $context;
}

/** Register native PM workspace fragments without claiming a private_* template. */
function af_adaptivethemeframework_register_pm_providers(): bool
{
    $providers = [
        ['pm_navigation', 'pm.navigation', static fn(array $context): string =>
            af_adaptivethemeframework_render_pm_navigation($context)],
        ['pm_quota', 'pm.quota', static fn(array $context): string =>
            (string)($context['native']['quota'] ?? '')],
        ['pm_notice', 'pm.notice', static fn(array $context): string =>
            (string)($context['native']['limit_warning'] ?? '')],
        ['pm_pagination', 'pm.pagination', static fn(array $context): string =>
            (string)($context['native']['pagination'] ?? '')],
        ['pm_actions', 'pm.actions', static fn(array $context): string =>
            (string)($context['native']['compose_link'] ?? '')
            . (string)($context['native']['empty_export_link'] ?? '')],
    ];
    $registered = false;
    foreach ($providers as [$key, $slot, $renderer]) {
        $registered = af_adaptivethemeframework_register_component([
            'owner' => 'mybb', 'key' => $key, 'slot' => $slot, 'renderer' => $renderer,
        ]) || $registered;
    }
    return $registered;
}

/**
 * Closed PM workspace contract. All HTML is transported after MyBB rendered
 * it; ATF does not derive folders, permissions, quota, actions, or tokens.
 */
function af_adaptivethemeframework_pm_context(array $state, array $values): array
{
    $nativeMap = [
        'pmspacebar' => 'quota',
        'limitwarning' => 'limit_warning',
        'multipage' => 'pagination',
        'composelink' => 'compose_link',
        'emptyexportlink' => 'empty_export_link',
    ];
    $native = [];
    foreach ($nativeMap as $source => $target) {
        $native[$target] = (string)($values[$source] ?? '');
    }

    return [
        'route' => 'private.php',
        'action' => (string)($state['action'] ?? ''),
        'folder' => [
            'id' => max(0, (int)($state['folder_id'] ?? 0)),
            'name' => (string)($state['folder_name'] ?? ''),
        ],
        'user' => ['uid' => max(0, (int)($state['uid'] ?? 0))],
        'identity' => [
            'url' => (string)($state['current_url'] ?? ''),
            'action' => (string)($state['action'] ?? ''),
        ],
        'folders' => is_array($state['folders'] ?? null) ? $state['folders'] : [],
        'permissions' => [
            'send' => !empty($state['can_send']),
            'track' => !empty($state['can_track']),
            'usercp' => !empty($state['can_usercp']),
        ],
        'native' => $native,
    ];
}

/** Render the PM-owned navigation without transporting the legacy UCP table. */
function af_adaptivethemeframework_render_pm_navigation(array $context): string
{
    global $lang;
    $action = (string)($context['action'] ?? '');
    $folderId = (int)($context['folder']['id'] ?? 0);
    $folderIsCurrent = in_array($action, ['', 'read'], true);
    $current = '';
    if (!empty($context['permissions']['send']) && $action === 'send') {
        $current = 'compose';
    } elseif (in_array($action, ['advanced_search', 'search', 'results', 'do_search'], true)) {
        $current = 'search';
    } elseif (in_array($action, ['tracking', 'stoptracking', 'stopalltracking'], true)) {
        $current = 'tracking';
    } elseif (in_array($action, ['folders', 'do_folders'], true)) {
        $current = 'folders';
    } elseif (in_array($action, ['empty', 'do_empty'], true)) {
        $current = 'empty';
    } elseif (in_array($action, ['export', 'do_export'], true)) {
        $current = 'export';
    }

    $escape = static fn(string $value): string => function_exists('htmlspecialchars_uni')
        ? htmlspecialchars_uni($value)
        : htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $label = static function(string $key) use ($lang, $escape): string {
        $value = is_object($lang) && isset($lang->{$key}) ? (string)$lang->{$key} : $key;
        return $escape($value);
    };
    $link = static function(string $key, string $url, string $text) use (&$current, $escape): string {
        $active = $current === $key;
        return '<li><a class="atf-pm-navigation__item'.($active ? ' is-active' : '').'" href="'
            .$escape($url).'"'.($active ? ' aria-current="page"' : '').'>'.$text.'</a></li>';
    };

    $primary = '';
    if (!empty($context['permissions']['usercp'])) {
        $primary .= $link('usercp', 'usercp.php', $label('atf_pm_usercp'));
    }
    if (!empty($context['permissions']['send'])) {
        $primary .= $link('compose', 'private.php?action=send', $label('atf_pm_compose'));
    }
    $unreadLabel = is_object($lang) ? (string)($lang->folder_unread ?? '') : '';
    foreach ((array)($context['folders'] ?? []) as $id => $name) {
        $id = (int)$id;
        // MyBB may expose its historical virtual Unread folder in pmfolders;
        // it has no canonical route of its own and is intentionally omitted.
        if ($id === 1 && $unreadLabel !== '' && (string)$name === $unreadLabel
            && array_key_exists(0, (array)$context['folders'])) {
            continue;
        }
        $key = 'folder-'.$id;
        if ($folderIsCurrent && $folderId === $id && $current === '') {
            $current = $key;
        }
        $primary .= $link($key, 'private.php?fid='.$id, $escape((string)$name));
    }

    $management = '';
    if (!empty($context['permissions']['track'])) {
        $management .= $link('tracking', 'private.php?action=tracking', $label('atf_pm_tracking'));
    }
    $management .= $link('search', 'private.php?action=advanced_search', $label('atf_pm_advanced_search'));
    $management .= $link('folders', 'private.php?action=folders', $label('atf_pm_edit_folders'));
    $management .= $link('empty', 'private.php?action=empty', $label('atf_pm_clear_folders'));
    $management .= $link('export', 'private.php?action=export', $label('atf_pm_export'));

    return '<nav class="atf-pm-navigation"'.af_atf_surface_attributes('mybb.pm.navigation').' aria-label="'.$label('private_messaging').'">'
        .'<div class="atf-pm-navigation__group"><ul>'.$primary.'</ul></div>'
        .'<div class="atf-pm-navigation__group atf-pm-navigation__group--management"><ul>'.$management.'</ul></div>'
        .'</nav>';
}

/** Materialize the PM slots while leaving every legacy template untouched. */
function af_adaptivethemeframework_compose_pm_workspace(): void
{
    global $mybb, $fid, $foldername, $foldernames, $pm;
    if (!defined('THIS_SCRIPT') || THIS_SCRIPT !== 'private.php') {
        return;
    }
    $action = is_object($mybb) ? (string)($mybb->input['action'] ?? '') : '';
    $uid = is_object($mybb) ? (int)($mybb->user['uid'] ?? 0) : 0;
    $currentUrl = function_exists('get_current_location')
        ? (string)get_current_location()
        : (string)($_SERVER['REQUEST_URI'] ?? '');
    $names = [
        'pmspacebar',
        'limitwarning', 'multipage', 'composelink', 'emptyexportlink',
    ];
    $values = [];
    foreach ($names as $name) {
        $values[$name] = (string)($GLOBALS[$name] ?? '');
    }
    // Core's shared posticons template is intentionally not leased by ATF. On
    // the compose surface it supplies only a row/cell wrapper around the icon
    // controls, so discard that table presentation while retaining the exact
    // permission-filtered controls and their names/values.
    if (isset($GLOBALS['posticons'])) {
        $GLOBALS['posticons'] = (string)preg_replace(
            '~</?(?:table|thead|tbody|tfoot|tr|th|td)\b[^>]*>~i',
            '',
            (string)$GLOBALS['posticons']
        );
    }
    $resolvedFid = (int)($fid ?? ($mybb->input['fid'] ?? 0));
    if ($action === 'read' && isset($pm['folder'])) {
        $resolvedFid = (int)$pm['folder'];
    }
    $context = af_adaptivethemeframework_pm_context([
        'action' => $action,
        'folder_id' => $resolvedFid,
        'folder_name' => (string)($foldername ?? ''),
        'uid' => $uid,
        'current_url' => $currentUrl,
        'folders' => is_array($foldernames ?? null) ? $foldernames : [],
        'can_send' => !empty($mybb->usergroup['cansendpms']),
        'can_track' => !empty($mybb->usergroup['cantrackpms']),
        'can_usercp' => !empty($mybb->usergroup['canusercp']),
    ], $values);
    foreach (['navigation', 'quota', 'notice', 'pagination', 'actions',
              'content', 'before_content', 'after_content'] as $name) {
        $GLOBALS['atf_pm_' . $name] = af_adaptivethemeframework_render_slot('pm.' . $name, $context);
    }
    $GLOBALS['atf_pm_context'] = $context;
}

/**
 * Convert the small, permission-filtered MyBB profile fragments to semantic
 * cards.  Core remains the data/permission owner; ATF only replaces the table
 * presentation.
 */
function af_adaptivethemeframework_profile_semantic_rows(string $html, string $mode = 'info'): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    $items = [];
    if (preg_match_all('~<tr\\b[^>]*>(.*?)</tr>~is', $html, $rows)) {
        foreach ($rows[1] as $rowHtml) {
            if (preg_match("~<t[dh]\\b[^>]*class=[\\\"'][^\\\"']*\\bthead\\b[^\\\"']*[\\\"'][^>]*>~i", $rowHtml)) {
                continue;
            }

            $cells = [];
            if (!preg_match_all('~<t[dh]\\b[^>]*>(.*?)</t[dh]>~is', $rowHtml, $cellMatches)) {
                continue;
            }
            foreach ($cellMatches[1] as $cellHtml) {
                $cellHtml = trim((string)$cellHtml);
                if ($cellHtml !== '') {
                    $cells[] = $cellHtml;
                }
            }
            if (!$cells) {
                continue;
            }

            if ($mode === 'info' && count($cells) >= 2) {
                $label = array_shift($cells);
                $value = implode(' ', $cells);
                $label = preg_replace('~^\\s*<(?:strong|b)\\b[^>]*>(.*?)</(?:strong|b)>\\s*:?\\s*$~is', '$1', $label) ?? $label;
                $items[] = '<div class="atf-profile-native__item">'
                    . '<div class="atf-profile-native__label">' . $label . '</div>'
                    . '<div class="atf-profile-native__value">' . $value . '</div>'
                    . '</div>';
                continue;
            }

            $items[] = '<div class="atf-profile-action-item">' . implode(' ', $cells) . '</div>';
        }
    }

    if (!$items && preg_match_all('~<li\\b[^>]*>(.*?)</li>~is', $html, $listItems)) {
        foreach ($listItems[1] as $itemHtml) {
            $itemHtml = trim((string)$itemHtml);
            if ($itemHtml !== '') {
                $items[] = '<div class="atf-profile-action-item">' . $itemHtml . '</div>';
            }
        }
    }

    if (!$items) {
        $flat = preg_replace('~</?(?:table|tbody|thead|tfoot|tr|td|th|ul|ol)\\b[^>]*>~i', '', $html) ?? $html;
        $flat = trim($flat);
        if ($flat !== '') {
            $items[] = '<div class="' . ($mode === 'info' ? 'atf-profile-native__item atf-profile-native__item--wide' : 'atf-profile-action-item') . '">' . $flat . '</div>';
        }
    }

    if (!$items) {
        return '';
    }

    $class = $mode === 'info' ? 'atf-profile-native__grid' : 'atf-profile-actions__grid';
    return '<div class="' . $class . '">' . implode('', $items) . '</div>';
}

function af_adaptivethemeframework_render_profile_main(array $context): string
{
    $profileFields = af_adaptivethemeframework_profile_semantic_rows(
        (string)($context['native']['profilefields'] ?? ''),
        'info'
    );
    $contacts = '';
    $signature = trim((string)($context['native']['signature'] ?? ''));

    $html = '';
    if ($profileFields !== '' || $contacts !== '') {
        $html .= '<section class="atf-profile-native"'.af_atf_surface_attributes('mybb.profile.fields').' aria-label="Дополнительная информация">';
        if ($profileFields !== '') {
            $html .= $profileFields;
        }
        if ($contacts !== '') {
            $html .= $contacts;
        }
        $html .= '</section>';
    }
    if ($signature !== '') {
        // A provider may already supply the shared disclosure; never nest a second frame.
        if (!str_contains($signature,'data-atf-signature')) $signature=af_adaptivethemeframework_signature_surface($signature,'profile',(int)($context['owner_uid']??$GLOBALS['memprofile']['uid']??0));
        $html .= '<section class="atf-profile-signature atf-profile-signature--disclosure">'
            . '<div class="atf-profile-signature__body">' . $signature . '</div></section>';
    }

    return $html;
}

function af_adaptivethemeframework_render_profile_actions(array $context): string
{
    if (function_exists('af_apui_render_profile_extra')) return (string)($context['sections']['extra'] ?? af_apui_render_profile_extra($context['native']));
    $mod = af_adaptivethemeframework_profile_semantic_rows(
        (string)($context['native']['modoptions'] ?? ''),
        'actions'
    );
    $admin = af_adaptivethemeframework_profile_semantic_rows(
        (string)($context['native']['adminoptions'] ?? ''),
        'actions'
    );

    $html = '';
    if ($mod !== '' || $admin !== '') {
        $html .= '<details class="atf-profile-tools">';
        $html .= '<summary class="atf-profile-tools__summary">'
            . '<span>Функции модератора и администратора</span>'
            . '<span class="atf-profile-tools__chevron" aria-hidden="true"></span>'
            . '</summary>';
        $html .= '<div class="atf-profile-tools__body">';
        if ($mod !== '') {
            $html .= '<section class="atf-profile-tools__group"><h3>Модератор</h3>' . $mod . '</section>';
        }
        if ($admin !== '') {
            $html .= '<section class="atf-profile-tools__group"><h3>Администратор</h3>' . $admin . '</section>';
        }
        $html .= '</div></details>';
    }

    $userActions = [];
    foreach ([
        'buddy_options' => 'Друзья',
        'ignore_options' => 'Игнорирование',
        'report_options' => 'Жалоба',
    ] as $key => $label) {
        $content = af_adaptivethemeframework_profile_semantic_rows(
            (string)($context['native'][$key] ?? ''),
            'actions'
        );
        if ($content !== '') {
            $userActions[] = '<section class="atf-profile-user-action">'
                . '<div class="atf-profile-user-action__label">' . htmlspecialchars_uni($label) . '</div>'
                . $content
                . '</section>';
        }
    }
    if ($userActions) {
        $html .= '<div class="atf-profile-user-actions">' . implode('', $userActions) . '</div>';
    }

    return $html;
}

/** Native profile fragments remain permission-owned by MyBB; ATF owns presentation only. */
function af_adaptivethemeframework_register_profile_providers(): bool
{
    $registered = af_adaptivethemeframework_register_component([
        'owner' => 'mybb', 'key' => 'profile_main', 'slot' => 'profile.main',
        'renderer' => 'af_adaptivethemeframework_render_profile_main',
    ]);
    $registered = af_adaptivethemeframework_register_component([
        'owner' => 'mybb', 'key' => 'profile_actions', 'slot' => 'profile.extra',
        'renderer' => 'af_adaptivethemeframework_render_profile_actions',
    ]) || $registered;
    return $registered;
}

/** A closed, deliberately whitelisted profile context (never $GLOBALS). */
function af_adaptivethemeframework_profile_context(array $member, array $values): array
{
    global $mybb;
    $uid = max(0, (int)($member['uid'] ?? 0));
    $viewerUid = is_object($mybb) ? max(0, (int)($mybb->user['uid'] ?? 0)) : 0;
    $memberKeys = ['uid', 'username', 'usergroup', 'displaygroup', 'avatar', 'usertitle', 'regdate', 'lastactive', 'postnum', 'threadnum', 'reputation', 'af_advancedpostcounter'];
    $avatars = function_exists('af_apui_get_profile_avatars')
        ? af_apui_get_profile_avatars($uid, false)
        : ['primary_avatar' => '', 'secondary_avatar' => '', 'display_avatar' => '', 'secondary_avatar_missing' => true];
    return [
        'uid' => $uid,
        'username' => (string)($member['username'] ?? ''),
        'member' => array_intersect_key($member, array_flip($memberKeys)),
        'identity' => array_intersect_key($values, array_flip([
            'formattedname', 'avatar', 'usertitle', 'groupimage', 'userstars',
            'online_status', 'memregdate', 'memlastvisitdate', 'timeonline', 'awaybit', 'bannedbit',
        ])),
        'avatars' => $avatars,
        'appearance' => [
            'uid_class' => $uid > 0 ? 'af-aa-profile-user-' . $uid : '',
            'element_theme_key' => trim((string)($values['element_theme_key'] ?? '')),
            'payload' => $uid > 0 && function_exists('af_aa_build_user_css_payload')
                ? (array)af_aa_build_user_css_payload($uid)
                : [],
        ],
        'native' => array_intersect_key($values, array_flip([
            'profilefields', 'contact_details', 'signature', 'modoptions',
            'adminoptions', 'buddy_options', 'ignore_options', 'report_options',
        ])),
        'viewer' => ['uid' => $viewerUid, 'is_owner' => $uid > 0 && $viewerUid === $uid],
        'sections' => (array)($values['sections'] ?? []),
        'providers' => (array)($values['providers'] ?? []),
    ];
}

/** Resolve every profile slot for the ATF-owned member_profile template. */
function af_adaptivethemeframework_compose_profile(): void
{
    global $memprofile;
    if (!is_array($memprofile)) return;
    $names = [
        'formattedname', 'avatar', 'usertitle', 'groupimage', 'userstars', 'online_status',
        'memregdate', 'memlastvisitdate', 'timeonline', 'awaybit', 'bannedbit', 'profilefields',
        'contact_details', 'signature', 'modoptions', 'adminoptions', 'buddy_options',
        'ignore_options', 'report_options',
    ];
    $values = [];
    foreach ($names as $name) $values[$name] = (string)($GLOBALS[$name] ?? '');
    $values['sections'] = [
        'info' => (string)($GLOBALS['af_apui_forum_info_grid'] ?? ''),
        'quick_links' => (string)($GLOBALS['af_apui_profile_quick_links'] ?? ''),
        'sheet' => (string)($GLOBALS['af_apui_character_sheet_tab'] ?? ''),
        'rewards' => '<div class="af-apui-lazy-placeholder" data-af-apui-lazy-tab="rewards">Загрузка…</div>',
        'timeline' => (string)($GLOBALS['af_apui_timeline_tab'] ?? ''),
        'activity' => (string)($GLOBALS['af_apui_activity_tab'] ?? ''),
        'extra' => (string)($GLOBALS['af_apui_profile_extra'] ?? ''),
    ];
    $values['providers'] = [
        'balance' => (string)($memprofile['balance'] ?? ''),
        'post_counter' => (string)($memprofile['advancedpostcounter'] ?? ''),
    ];
    $elementKey = function_exists('af_apui_profile_element_key') ? af_apui_profile_element_key((int)($memprofile['uid'] ?? 0)) : '';
    $values['element_theme_key'] = htmlspecialchars_uni($elementKey);
    if (function_exists('af_elementtheme_mark_surface')) af_elementtheme_mark_surface('profile', $elementKey);
    $context = af_adaptivethemeframework_profile_context($memprofile, $values);
    foreach (['hero', 'navigation', 'forum_info', 'quick_links', 'character_sheet', 'rewards', 'timeline',
        'activity', 'extra', 'balance', 'post_counter', 'before_content', 'main', 'after_content'] as $name) {
        $GLOBALS['atf_profile_' . $name] = af_adaptivethemeframework_render_slot('profile.' . $name, $context);
    }
    $GLOBALS['atf_profile_context'] = $context;
    $GLOBALS['atf_profile_frame'] = af_atf_component_frame('profile');
}

/** Register native controls as one indivisible, permission-safe provider. */
function af_adaptivethemeframework_register_post_providers(): bool
{
    $registered = af_adaptivethemeframework_register_component([
        'owner' => 'mybb', 'key' => 'post_actions', 'slot' => 'post.actions',
        'renderer' => static fn(array $context): string => (string)($context['post']['actions_html'] ?? ''),
    ]);
    return af_adaptivethemeframework_register_component([
        'owner' => 'mybb', 'key' => 'post_profile_actions', 'slot' => 'post.author.profile_actions',
        'renderer' => static fn(array $context): string => (string)($context['post']['profile_actions_html'] ?? ''),
    ]) || $registered;
}

/**
 * Add accessible labels to MyBB's native post controls without replacing them.
 *
 * The original element, URL, onclick handler and permission-dependent markup
 * remain byte-for-byte intact apart from the presentation attributes below.
 */
function af_adaptivethemeframework_label_post_controls(string $html, array $labels): string
{
    if ($html === '') return '';

    return preg_replace_callback('~<(a|button)\b[^>]*>~i', static function (array $match) use ($labels): string {
        $tag = $match[0];
        $class = '';
        if (preg_match('~\bclass\s*=\s*(["\'])(.*?)\1~is', $tag, $classMatch)) {
            $class = ' ' . preg_replace('~\s+~', ' ', strtolower($classMatch[2])) . ' ';
        }

        $label = '';
        foreach ($labels as $className => $candidate) {
            if ($className === '*') {
                $label = $candidate;
                continue;
            }
            if (str_contains($class, ' ' . strtolower($className) . ' ')) {
                $label = $candidate;
                break;
            }
        }
        if ($label === '') return $tag;

        $escaped = htmlspecialchars($label, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $attributes = '';
        if (!preg_match('~\btitle\s*=~i', $tag)) $attributes .= ' title="' . $escaped . '"';
        if (!preg_match('~\bdata-af-title\s*=~i', $tag)) $attributes .= ' data-af-title="' . $escaped . '"';
        if (!preg_match('~\baria-label\s*=~i', $tag)) $attributes .= ' aria-label="' . $escaped . '"';

        return substr($tag, 0, -1) . $attributes . '>';
    }, $html) ?? $html;
}

/**
 * Replace only the presentational contents of one native postbit control.
 * The opening tag is kept intact so MyBB URLs, onclick handlers, data
 * attributes, tokens and permission-filtered presence remain authoritative.
 */
/**
 * The author name may be decorated by AdvancedAlertsAndMentions as a mention
 * trigger. The profile icon is a second presentation of the same native
 * profile link and must remain ordinary navigation, not another mention
 * trigger. Strip only AAM's trigger metadata from this copied control.
 */
function af_adaptivethemeframework_profile_navigation_control(string $html): string
{
    if ($html === '') return '';

    return preg_replace_callback(
        '~<a\\b([^>]*)>~i',
        static function (array $match): string {
            $attributes = $match[1];
            $isMentionTrigger = preg_match(
                '~(?:^|\\s)class\\s*=\\s*(["\'])(?:(?!\\1).)*\\b(?:af-aam-mention-user|mention_user)\\b(?:(?!\\1).)*\\1~is',
                $attributes
            ) || preg_match('~\\sdata-mention\\s*=\\s*(["\'])1\\1~i', $attributes);

            if (!$isMentionTrigger) {
                return $match[0];
            }

            if (preg_match('~\\bclass\\s*=\\s*(["\'])(.*?)\\1~is', $attributes, $classMatch)) {
                $classes = preg_split('~\\s+~', trim($classMatch[2])) ?: [];
                $classes = array_values(array_filter(
                    $classes,
                    static fn(string $class): bool => !in_array(
                        strtolower($class),
                        ['af-aam-mention-user', 'mention_user'],
                        true
                    )
                ));

                if ($classes) {
                    $replacement = 'class=' . $classMatch[1] . implode(' ', $classes) . $classMatch[1];
                    $attributes = preg_replace(
                        '~\\bclass\\s*=\\s*(["\'])(.*?)\\1~is',
                        $replacement,
                        $attributes,
                        1
                    ) ?? $attributes;
                } else {
                    $attributes = preg_replace(
                        '~\\s*\\bclass\\s*=\\s*(["\'])(.*?)\\1~is',
                        '',
                        $attributes,
                        1
                    ) ?? $attributes;
                }
            }

            $attributes = preg_replace(
                '~\\s+data-(?:uid|username|mention)\\s*=\\s*(["\'])(?:(?!\\1).)*\\1~is',
                '',
                $attributes
            ) ?? $attributes;

            return '<a' . $attributes . '>';
        },
        $html,
        1
    ) ?? $html;
}

function af_adaptivethemeframework_iconize_post_control(string $html, string $label, string $icon, string $presentationClass = 'atf-post__profile-action'): string
{
    if ($html === '') return '';

    $html = af_adaptivethemeframework_label_post_controls($html, ['*' => $label]);
    $icon = preg_replace('~[^a-z0-9-]~i', '', $icon) ?? '';
    $presentationClass = preg_replace('~[^a-z0-9_-]~i', '', $presentationClass) ?? '';
    if ($icon === '' || $presentationClass === '') return $html;

    static $cache = [];
    $cacheKey = $html . "\0" . $label . "\0" . $icon . "\0" . $presentationClass;
    if (isset($cache[$cacheKey])) return $cache[$cacheKey];
    return $cache[$cacheKey] = preg_replace_callback(
        '~<(a|button)\b([^>]*)>.*?</\1>~is',
        static function (array $match) use ($icon, $presentationClass): string {
            $tagName = strtolower($match[1]);
            $attributes = $match[2];

            if (preg_match('~\bclass\s*=\s*(["\'])(.*?)\1~is', $attributes, $classMatch)) {
                $classes = trim($classMatch[2]);
                if (!preg_match('~(?:^|\s)' . preg_quote($presentationClass, '~') . '(?:\s|$)~', $classes)) {
                    $replacement = 'class=' . $classMatch[1] . trim($classes . ' ' . $presentationClass) . $classMatch[1];
                    $attributes = preg_replace(
                        '~\bclass\s*=\s*(["\'])(.*?)\1~is',
                        $replacement,
                        $attributes,
                        1
                    ) ?? $attributes;
                }
            } else {
                $attributes .= ' class="' . $presentationClass . '"';
            }

            return '<' . $tagName . $attributes . '><i class="fa-solid ' . $icon . '" aria-hidden="true"></i></' . $tagName . '>';
        },
        $html,
        1
    ) ?? $html;
}

/** Count visible characters in the raw MyBB/BBCode message, never rendered HTML. */
function af_adaptivethemeframework_post_text_count(string $message): int
{
    // Remove non-visible MyCode payload first, then tags while retaining their
    // captions/content. This mirrors MyBB's text-oriented handling without
    // coupling the presentation layer to the rendered parser output.
    $message = preg_replace('~\[(?:img|video)(?:=[^\]]*)?\].*?\[/(?:img|video)\]~isu', '', $message) ?? $message;
    $message = preg_replace('~\[(?:email|url)(?:=[^\]]*)?\](.*?)\[/(?:email|url)\]~isu', '$1', $message) ?? $message;
    $message = preg_replace('~\[/?[a-z][a-z0-9]*(?:=[^\]]*)?\]~iu', '', $message) ?? $message;
    $message = html_entity_decode(strip_tags($message), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $message = trim($message);
    if ($message === '') return 0;
    return function_exists('my_strlen') ? (int)my_strlen($message)
        : (function_exists('mb_strlen') ? (int)mb_strlen($message, 'UTF-8') : strlen($message));
}

/** The postbit_prev hook is the last reliable source of raw message text. */
function af_adaptivethemeframework_capture_post_text_count(array &$post): void
{
    $post['af_post_char_count'] = af_adaptivethemeframework_post_text_count((string)($post['message'] ?? ''));
    // This hook only runs for a composed preview. Keep the post presentation,
    // but do not manufacture permalink/date/actions metadata for an unpublished post.
    $post['af_atf_is_preview'] = true;
}

/**
 * Closed post-provider contract: pid/tid/uid and a curated `post` payload.
 * The payload is deliberately not the complete MyBB row. Native controls are
 * passed through rather than rebuilt, preserving permissions and tokens.
 */
function af_adaptivethemeframework_post_context(array $post): array
{
    $profileActionKeys = [
        'button_email', 'button_pm', 'button_www', 'button_find', 'button_rep',
    ];
    $actionKeys = [
        'button_edit', 'button_quickdelete', 'button_quickrestore', 'button_quote',
        'button_multiquote', 'button_report', 'button_warn', 'button_purgespammer',
        'button_approve', 'button_unapprove', 'button_restore',
        'button_reply_pm', 'button_replyall_pm', 'button_forward_pm', 'button_delete_pm',
    ];
    $actionPresentation = [
        'button_edit' => ['Редактировать', 'fa-pen-to-square'],
        'button_quickdelete' => ['Удалить', 'fa-trash'],
        'button_quickrestore' => ['Восстановить', 'fa-rotate-left'],
        'button_quote' => ['Ответить', 'fa-reply'],
        'button_multiquote' => ['Цитировать', 'fa-quote-left'],
        'button_report' => ['Пожаловаться', 'fa-flag'],
        'button_warn' => ['Предупредить', 'fa-triangle-exclamation'],
        'button_purgespammer' => ['Пометить спамером', 'fa-ban'],
        'button_approve' => ['Одобрить', 'fa-check'],
        'button_unapprove' => ['Снять одобрение', 'fa-xmark'],
        'button_restore' => ['Восстановить', 'fa-rotate-left'],
        'button_reply_pm' => ['Ответить', 'fa-reply'],
        'button_replyall_pm' => ['Ответить всем', 'fa-reply-all'],
        'button_forward_pm' => ['Переслать', 'fa-share'],
        'button_delete_pm' => ['Удалить', 'fa-trash'],
    ];
    $actions = '';
    foreach ($actionKeys as $key) {
        $control = (string)($post[$key] ?? '');
        if ($control === '') continue;
        [$label, $icon] = $actionPresentation[$key];
        $actions .= af_adaptivethemeframework_iconize_post_control(
            $control,
            $label,
            $icon,
            'atf-post__management-action'
        );
    }
    $profileActions = '';
    if (!empty($post['profilelink'])) {
        $profileActions .= af_adaptivethemeframework_iconize_post_control(
            af_adaptivethemeframework_profile_navigation_control((string)$post['profilelink']),
            'Профиль',
            'fa-user'
        );
    }
    $profileActionPresentation = [
        'button_email' => ['E-mail', 'fa-envelope'],
        'button_pm' => ['ЛС', 'fa-message'],
        'button_www' => ['Сайт', 'fa-globe'],
        'button_find' => ['Поиск', 'fa-magnifying-glass'],
        'button_rep' => ['Оценить', 'fa-thumbs-up'],
    ];
    foreach ($profileActionKeys as $key) {
        $control = (string)($post[$key] ?? '');
        if ($control === '') continue;
        [$label, $icon] = $profileActionPresentation[$key];
        $profileActions .= af_adaptivethemeframework_iconize_post_control($control, $label, $icon);
    }
    $keys = [
        'username', 'profilelink', 'useravatar', 'usertitle', 'groupimage', 'userstars',
        'postdate', 'posturl', 'subject', 'subject_extra', 'icon', 'editedmsg',
        'attachments', 'signature', 'iplogged', 'poststatus', 'input_editreason',
        'af_aa_user_class', 'af_apui_presence_html', 'af_apui_profile_fields_html',
        'af_apui_author_statistics_html', 'af_apui_actionbar_html', 'af_apui_rail_html', 'af_apui_character_name_html',
        'af_apui_plaque_html', 'advancedpostcounter', 'af_apc_atf_html',
        'af_apui_secondary_avatar', 'af_apui_display_avatar', 'af_apf_secondary_avatar_url', 'af_atf_primary_avatar', 'af_atf_secondary_avatar',
        'af_post_char_count', 'af_post_char_count_formatted',
    ];
    $data = ['actions_html' => $actions, 'profile_actions_html' => $profileActions];
    foreach ($keys as $key) $data[$key] = (string)($post[$key] ?? '');
    return ['pid' => max(0, (int)($post['pid'] ?? 0)),
        'tid' => max(0, (int)($post['tid'] ?? 0)),
        'uid' => max(0, (int)($post['uid'] ?? 0)), 'post' => $data,
        'appearance' => function_exists('af_aa_get_post_appearance_context')
            ? af_aa_get_post_appearance_context(max(0,(int)($post['pid']??0)),max(0,(int)($post['uid']??0))) : null];
}

/** Materialize every post slot without imposing a DOM or changing templates. */
function af_adaptivethemeframework_resolve_post_secondary_avatar(array $post): string
{
    $uid = max(0, (int)($post['uid'] ?? 0));
    if ($uid <= 0) {
        return '';
    }

    // Prefer APF's postbit payload when its hook already ran.
    $secondary = trim((string)($post['af_apf_secondary_avatar_url'] ?? ''));

    if ($secondary === '') $secondary = (string)($GLOBALS['af_adaptivethemeframework_author_data'][$uid]['secondary'] ?? '');

    if ($secondary === '') {
        return '';
    }

    $username = (string)($post['username'] ?? '');
    return '<img src="' . htmlspecialchars_uni($secondary)
        . '" alt="' . htmlspecialchars_uni($username)
        . '" class="af-apf-secondary-avatar-image atf-post__secondary-avatar-image" loading="lazy" decoding="async">';
}

/** Resolve approved character identity through AdvancedElementTheme. */
function af_adaptivethemeframework_post_element(int $uid): string
{
    $cache =& $GLOBALS['af_adaptivethemeframework_post_elements'];
    if (!is_array($cache)) $cache = [];
    if ($uid <= 0) return '';
    if (array_key_exists($uid, $cache)) return $cache[$uid];
    $payload = function_exists('af_apui_get_profile_character_payload')
        ? (array)af_apui_get_profile_character_payload($uid) : [];
    $fields = (array)($payload['fields'] ?? []);
    $field = (array)($fields['character_element'] ?? []);
    $value = trim((string)($field['value'] ?? $field['raw'] ?? $field['key'] ?? ''));

    // Knowledge Base owns identity; AdvancedElementTheme owns presentation. Unknown/missing values must remain neutral; never manufacture an
    // accent from uid, group, appearance, or any other author attribute.
    return $cache[$uid] = function_exists('af_elementtheme_resolve_surface_key')
        ? af_elementtheme_resolve_surface_key($uid, 'postbit', $value)
        : '';
}

/** Load every reputation entry for a thread once, never once per post. */
function af_adaptivethemeframework_thread_reputation(int $tid): array
{
    static $cache = [];
    if ($tid <= 0) return [];
    if (isset($cache[$tid])) return $cache[$tid];
    global $db;
    $cache[$tid] = [];
    if (!is_object($db)) return [];
    $query = $db->query("SELECT r.pid,r.adduid,r.reputation,r.comments,u.username
        FROM {$db->table_prefix}reputation r
        INNER JOIN {$db->table_prefix}posts p ON p.pid=r.pid
        LEFT JOIN {$db->table_prefix}users u ON u.uid=r.adduid
        WHERE p.tid=" . (int)$tid . " AND r.pid>0 ORDER BY r.dateline DESC");
    while ($row = $db->fetch_array($query)) $cache[$tid][(int)$row['pid']][] = $row;
    return $GLOBALS['af_adaptivethemeframework_reputation'][$tid] = $cache[$tid];
}

function af_adaptivethemeframework_post_reputation(array $post): string
{
    $escape = static fn(string $value): string => function_exists('htmlspecialchars_uni')
        ? htmlspecialchars_uni($value)
        : htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $pid = (int)($post['pid'] ?? 0); $uid = (int)($post['uid'] ?? 0);
    $tid = (int)($post['tid'] ?? 0);
    $canAdd = trim((string)($post['button_rep'] ?? '')) !== '' && $uid > 0 && $pid > 0;
    $memoKey = $tid . ':' . $pid . ':' . $uid . ':' . (int)$canAdd;
    if (isset($GLOBALS['af_adaptivethemeframework_reputation_html'][$memoKey])) return $GLOBALS['af_adaptivethemeframework_reputation_html'][$memoKey];
    $all = (array)($GLOBALS['af_adaptivethemeframework_reputation'][$tid] ?? []);
    $entries = (array)($all[$pid] ?? []); $score = 0; $rows = '';
    foreach ($entries as $entry) {
        $value = (int)$entry['reputation']; $score += $value;
        $comment = trim((string)$entry['comments']);
        if (function_exists('my_substr')) $comment = my_substr($comment, 0, 80);
        else $comment = substr($comment, 0, 80);
        $rows .= '<li><strong>' . $escape((string)($entry['username'] ?: 'Удалённый пользователь'))
            . '</strong> <span>' . ($value > 0 ? '+' : '') . $value . '</span>'
            . ($comment !== '' ? '<small>' . $escape($comment) . '</small>' : '') . '</li>';
    }
    $scoreText = ($score > 0 ? '+' : '') . $score;
    $canAdd = trim((string)($post['button_rep'] ?? '')) !== '' && $uid > 0 && $pid > 0;
    $heart = $canAdd ? '<button type="button" class="atf-post-reputation__heart" title="Оценить сообщение" aria-label="Оценить сообщение" onclick="event.stopPropagation(); MyBB.reputation('.$uid.','.$pid.'); return false;"><i class="fa-solid fa-heart" aria-hidden="true"></i></button>' : '<span class="atf-post-reputation__heart" aria-hidden="true"><i class="fa-solid fa-heart"></i></span>';
    return $GLOBALS['af_adaptivethemeframework_reputation_html'][$memoKey] = '<div class="atf-post-reputation">'.$heart.'<button type="button" class="atf-post-reputation__score" aria-haspopup="true" aria-expanded="false">'.$escape($scoreText).'</button>'
        .'<div class="atf-post-reputation__popover" role="tooltip"><strong>Оценки сообщения</strong>'
        .($rows !== '' ? '<ul>'.$rows.'</ul>' : '<span>Оценок пока нет</span>').'</div></div>';
}

function af_adaptivethemeframework_posturl_checkbox_first(string $html): string
{
    if ($html === '' || stripos($html, 'checkbox') === false) {
        return $html;
    }

    if (!preg_match('~<input\b[^>]*\btype=(["\'])checkbox\1[^>]*>~i', $html, $match, PREG_OFFSET_CAPTURE)) {
        return $html;
    }

    $checkbox = (string)$match[0][0];
    $offset = (int)$match[0][1];
    $without = trim(substr($html, 0, $offset) . substr($html, $offset + strlen($checkbox)));

    if ($without === '') {
        return $checkbox;
    }

    return $checkbox . ' ' . $without;
}

/** Data hook: all lookups happen before the late, query-free layout hook. */
function af_adaptivethemeframework_preload_postbit_data(array &$post): void
{
    global $db, $pids;
    $uid = max(0, (int)($post['uid'] ?? 0));
    $tid = max(0, (int)($post['tid'] ?? 0));
    $pagePids = is_string($pids) ? array_map('intval', explode(',', $pids)) : [];
    $pagePids[] = (int)($post['pid'] ?? 0);
    $pagePids = array_values(array_unique(array_filter($pagePids, static fn(int $id): bool => $id > 0)));
    if ($tid > 0 && is_object($db)) {
        $missingPids = array_values(array_filter($pagePids, static fn(int $id): bool =>
            !isset($GLOBALS['af_adaptivethemeframework_reputation_pids'][$tid][$id])));
        if ($missingPids) {
            foreach ($missingPids as $id) {
                $GLOBALS['af_adaptivethemeframework_reputation_pids'][$tid][$id] = true;
                $GLOBALS['af_adaptivethemeframework_reputation'][$tid][$id] = [];
            }
            $query = $db->query("SELECT r.pid,r.adduid,r.reputation,r.comments,u.username
                FROM {$db->table_prefix}reputation r
                LEFT JOIN {$db->table_prefix}users u ON u.uid=r.adduid
                WHERE r.pid IN (" . implode(',', $missingPids) . ") ORDER BY r.dateline DESC");
            while ($row = $db->fetch_array($query)) $GLOBALS['af_adaptivethemeframework_reputation'][$tid][(int)$row['pid']][] = $row;
            $GLOBALS['af_adaptivethemeframework_reputation_html'] = [];
        }
    }
    $uids = $uid > 0 ? [$uid] : [];
    if (defined('THIS_SCRIPT') && THIS_SCRIPT === 'showthread.php'
        && empty($GLOBALS['af_adaptivethemeframework_authors_preloaded'])) {
        $GLOBALS['af_adaptivethemeframework_authors_preloaded'] = true;
        if (isset($GLOBALS['af_cs_showthread_page_uids'])) {
            $uids = array_merge($uids, (array)$GLOBALS['af_cs_showthread_page_uids']);
        } elseif (is_object($db) && is_string($pids) && $pids !== '') {
            $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $pids)), static fn(int $id): bool => $id > 0)));
            if ($ids) {
                $query = $db->simple_select('posts', 'DISTINCT uid', 'pid IN (' . implode(',', $ids) . ') AND uid>0');
                while ($row = $db->fetch_array($query)) $uids[] = (int)$row['uid'];
            }
        }
    }
    $uids = array_values(array_unique(array_filter($uids, static fn(int $id): bool => $id > 0
        && !isset($GLOBALS['af_adaptivethemeframework_author_data'][$id]))));
    if (!$uids) return;
    if (function_exists('af_apf_preload_system_values') && defined('AF_APF_SECONDARY_AVATAR_KEY')) {
        af_apf_preload_system_values($uids, AF_APF_SECONDARY_AVATAR_KEY);
    }
    if (function_exists('af_characterworkflow_preload_active_applications')) {
        af_characterworkflow_preload_active_applications($uids);
    }
    if (function_exists('af_elementtheme_preload_surface_contexts')) af_elementtheme_preload_surface_contexts($uids);
    $elements = null;
    if (function_exists('af_atf_preload_author_elements')) $elements = af_atf_preload_author_elements($uids);
    foreach ($uids as $id) {
        $GLOBALS['af_adaptivethemeframework_author_data'][$id] = [
            'secondary' => function_exists('af_apf_get_secondary_avatar') ? af_apf_get_secondary_avatar($id) : '',
            'element' => $elements !== null
                ? (function_exists('af_elementtheme_resolve_surface_key') ? af_elementtheme_resolve_surface_key($id, 'postbit', (string)($elements[$id] ?? '')) : '')
                : af_adaptivethemeframework_post_element($id),
        ];
    }
}

function af_adaptivethemeframework_compose_postbit(array &$post): void
{
    foreach (['post', 'post-plaque', 'post-reputation', 'post-divider', 'post-portrait'] as $role) {
        $post['af_atf_frame_'.str_replace('-', '_', $role)] = af_atf_component_frame($role);
    }
    // Preserve the historical template field for third-party templates.
    $post['af_atf_gothic_frame'] = $post['af_atf_frame_post'];
    // The composed post frame is the ATF-owned postbit root; mark the protected surface there.
    $surface = af_atf_surface_attributes('atf.postbit.composition');
    if ($surface !== '' && $post['af_atf_frame_post'] !== ''
        && strpos($post['af_atf_frame_post'], 'data-atf-component=') === false) {
        $post['af_atf_frame_post'] = (string)preg_replace('~<span\b~', '<span'.$surface, $post['af_atf_frame_post'], 1);
    }
    $post['af_atf_signature_html'] = af_adaptivethemeframework_signature_markup(
        (string)($post['signature'] ?? ''), (string)($post['pid'] ?? 'preview')
    );
    // Primary MyBB avatar and APF secondary avatar are separate surfaces.
    // Never overwrite $post['useravatar'] here.
    $post['posturl'] = af_adaptivethemeframework_posturl_checkbox_first((string)($post['posturl'] ?? ''));
    $post['af_atf_primary_avatar'] = (string)($post['useravatar'] ?? '');
    $post['af_atf_secondary_avatar'] = af_adaptivethemeframework_resolve_post_secondary_avatar($post);
    $post['af_atf_element'] = (string)($GLOBALS['af_adaptivethemeframework_author_data'][(int)($post['uid'] ?? 0)]['element'] ?? '');
    if (function_exists('af_elementtheme_mark_surface')) af_elementtheme_mark_surface('postbit', $post['af_atf_element']);
    $post['af_atf_online_indicator'] = strpos((string)($post['af_apui_presence_html'] ?? ''), 'presence-dot--online') !== false ? '<span class="atf-post__online-indicator" title="На форуме" aria-label="На форуме"></span>' : '';
    $post['af_atf_post_reputation_html'] = af_adaptivethemeframework_post_reputation($post);
    if (!isset($post['af_post_char_count'])) {
        $post['af_post_char_count'] = af_adaptivethemeframework_post_text_count((string)($post['message'] ?? ''));
    }
    $count = max(0, (int)$post['af_post_char_count']);
    $post['af_post_char_count_formatted'] = function_exists('my_number_format')
        ? (string)my_number_format($count) : number_format($count, 0, '.', ' ');

    $context = af_adaptivethemeframework_post_context($post);
    $post['af_atf_context'] = ['pid' => $context['pid'], 'tid' => $context['tid'], 'uid' => $context['uid']];
    $post['af_atf_slots'] = [];
    static $postSlots = null;
    if ($postSlots === null) $postSlots = array_values(array_filter(af_adaptivethemeframework_slots(),
        static fn(string $slot): bool => strncmp($slot, 'post.', 5) === 0));
    foreach ($postSlots as $slot) $post['af_atf_slots'][$slot] = af_adaptivethemeframework_render_slot($slot, $context);
    $post['af_atf_meta_line'] = '';
    if (empty($post['af_atf_is_preview'])) {
        $post['af_atf_meta_line'] = '<div class="atf-post__meta-line">'
            . '<span class="atf-post__permalink">' . (string)($post['posturl'] ?? '') . '</span>'
            . '<span class="post_date atf-post__date"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i> ' . (string)($post['postdate'] ?? '') . '</span>'
            . af_adaptivethemeframework_post_meta_actions($post['af_post_char_count_formatted'], (string)($post['af_atf_slots']['post.actions'] ?? ''))
            . '</div>';
    }
}

function af_adaptivethemeframework_post_meta_actions(?string $count, string $actions): string
{
    return ($count === null ? '' : '<span class="atf-post__char-count" title="символов в посте" data-af-title="символов в посте">'
        .'<i class="fa-solid fa-file-lines" aria-hidden="true"></i><span class="atf-post__char-count-value">'
        .$count.'</span><span class="atf-post__char-count-label">символов</span></span>')
        .'<div class="atf-post__management postbit_buttons" aria-label="Управление сообщением">'.$actions.'</div>';
}

/** Register MyBB-owned thread data which a future showthread layout composes. */
function af_adaptivethemeframework_register_thread_providers(): bool
{
    return af_adaptivethemeframework_register_component([
        'owner' => 'mybb',
        'key' => 'thread_breadcrumbs',
        'slot' => 'thread.breadcrumbs',
        'renderer' => 'af_adaptivethemeframework_render_thread_breadcrumbs',
    ]);
}

/** Breadcrumb HTML is supplied by showthread composition, never recovered from the DOM. */
function af_adaptivethemeframework_render_thread_breadcrumbs(array $context): string
{
    return (string)($context['breadcrumbs_html'] ?? '');
}

/**
 * Closed data contract for a future ATF showthread presentation.
 *
 * Rendered MyBB controls stay explicit because recreating them would risk
 * dropping permissions, tokens, element ids, or JavaScript behaviour.
 */
function af_adaptivethemeframework_showthread_context(array $thread, int $fid, array $rendered = []): array
{
    $context = [
        'tid' => max(0, (int)($thread['tid'] ?? 0)),
        'fid' => max(0, $fid),
        'uid' => max(0, (int)($thread['uid'] ?? 0)),
        'username' => (string)($thread['username'] ?? ''),
        'subject' => (string)($thread['subject'] ?? ''),
        'dateline' => max(0, (int)($thread['dateline'] ?? 0)),
        'lastpost' => max(0, (int)($thread['lastpost'] ?? 0)),
        'posts_html' => (string)($rendered['posts_html'] ?? ''),
        'breadcrumbs_html' => (string)($rendered['breadcrumbs_html'] ?? ''),
    ];
    foreach (['quickreply_html', 'moderation_html', 'poll_html', 'thread_tools_html',
              'pagination_html', 'javascript_html'] as $key) {
        $context[$key] = (string)($rendered[$key] ?? '');
    }
    return $context;
}

/** Compose the five ATF thread slots after MyBB has rendered every control. */
function af_adaptivethemeframework_compose_thread_browsers(): void
{
    global $db, $mybb, $lang, $usersbrowsing, $doneusers, $guestcount, $inviscount;

    if (!defined('THIS_SCRIPT') || THIS_SCRIPT !== 'showthread.php' || !is_object($db) || !is_object($mybb)) {
        return;
    }
    $uids = array_values(array_unique(array_filter(array_map('intval', array_keys((array)($doneusers ?? []))))));
    $avatars = '';
    $visibleCount = 0;
    if ($uids) {
        $query = $db->simple_select(
            'users',
            'uid,username,avatar,invisible,usergroup,displaygroup',
            'uid IN (' . implode(',', $uids) . ')',
            ['order_by' => 'username', 'order_dir' => 'ASC']
        );
        $fallback = htmlspecialchars_uni(af_adaptivethemeframework_default_avatar_url());
        while ($user = $db->fetch_array($query)) {
            $uid = (int)($user['uid'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $visible = (int)($user['invisible'] ?? 0) !== 1
                || (int)($mybb->usergroup['canviewwolinvis'] ?? 0) === 1
                || $uid === (int)($mybb->user['uid'] ?? 0);
            if (!$visible) {
                continue;
            }
            ++$visibleCount;
            if ($visibleCount > 8) continue;
            $username = trim(strip_tags((string)($user['username'] ?? '')));
            $avatar = trim((string)($user['avatar'] ?? ''));
            if ($avatar === '') {
                $avatar = $fallback;
            } else {
                $avatar = htmlspecialchars_uni($avatar);
            }
            $profile = function_exists('get_profile_link')
                ? get_profile_link($uid)
                : 'member.php?action=profile&amp;uid=' . $uid;
            $label = htmlspecialchars_uni($username !== '' ? $username : ('#' . $uid));
            $avatars .= '<a class="atf-thread-browser" href="' . htmlspecialchars_uni((string)$profile)
                . '" title="' . $label . '" aria-label="' . $label . '">'
                . '<img src="' . $avatar . '" alt="" loading="lazy" decoding="async"></a>';
        }
    }

    $meta = [];
    $guests = max(0, (int)($guestcount ?? 0));
    if ($guests > 0) {
        $meta[] = $guests . ' ' . ($guests === 1 ? 'гость' : 'гостей');
    }
    $hidden = max(0, (int)($inviscount ?? 0));
    if ($hidden > 0 && (int)($mybb->usergroup['canviewwolinvis'] ?? 0) !== 1) {
        $meta[] = $hidden . ' скрыт.';
    }

    if ($avatars === '' && !$meta) {
        $usersbrowsing = '';
        return;
    }

    if ($visibleCount > 8) $avatars .= '<span class="atf-thread-browser atf-thread-browser--more" title="Ещё участников: '.($visibleCount-8).'">+'.($visibleCount-8).'</span>';
    $labelText = isset($lang->users_browsing_thread)
        ? rtrim(strip_tags((string)$lang->users_browsing_thread), " \t\n\r\0\x0B:")
        : 'Пользователи, просматривающие тему';
    $usersbrowsing = '<div class="atf-thread-browsers">'
        . '<span class="atf-thread-browsers__label">' . htmlspecialchars_uni($labelText) . ' <span class="atf-thread-browsers__count">'.$visibleCount.'</span></span>'
        . '<span class="atf-thread-browsers__avatars">' . $avatars . '</span>'
        . ($meta ? '<span class="atf-thread-browsers__meta">' . htmlspecialchars_uni(implode(' · ', $meta)) . '</span>' : '')
        . '</div>';
}

/** Present native thread actions as labelled SVG buttons without changing their URLs. */
function af_adaptivethemeframework_thread_tool(string $html, string $path): string
{
    return (string)preg_replace_callback('~<a\b([^>]*)>(.*?)</a>~is', static function ($match) use ($path) {
        $label = htmlspecialchars_uni(trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES, 'UTF-8')));
        $attributes = preg_replace('~\s+(?:title|aria-label)\s*=\s*(?:"[^"]*"|\'[^\']*\')~i', '', $match[1]);
        return '<a'.$attributes.' title="'.$label.'" aria-label="'.$label.'"><svg class="atf-thread-tool__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$path.'</svg><span class="atf-thread-tool__label">'.$label.'</span></a>';
    }, $html);
}

/** A request-local template selection, restored before the next native postbit. */
function af_adaptivethemeframework_restore_first_post_template(): void
{
    global $templates;
    $saved = $GLOBALS['af_atf_first_post_template'] ?? null;
    if ($saved === null) { return; }
    $templates->cache[$saved['name']] = $saved['source'];
    unset($GLOBALS['af_atf_first_post_template']);
}

function af_adaptivethemeframework_has_thread_fields_slot(): bool
{
    global $templates;
    $source = preg_replace('~<!--.*?-->~s', '', (string)$templates->get('showthread', 0, 0));
    return preg_match('~>\s*\{\$atf_thread_fields\}\s*<~', (string)$source) === 1;
}

function af_adaptivethemeframework_select_first_post_template(array &$post): void
{
    global $thread, $fid, $mybb, $templates, $db;
    $tid = (int)($thread['tid'] ?? 0);
    $pid = (int)($post['pid'] ?? 0);
    if (!$tid || !$pid || (int)($thread['firstpost'] ?? 0) !== $pid || (int)($post['tid'] ?? 0) !== $tid) {
        return;
    }
    $GLOBALS['af_atf_rendered_first_post_pid'] = $pid;
    $fallback = $GLOBALS['af_atf_first_post_fields'][$tid] ?? null;
    if (!empty($mybb->dev_mode)
        || empty($fallback['compact']) || $fallback['pid'] !== $pid || ($post['message'] ?? '') !== $fallback['fallback']
        || (int)($thread['visible'] ?? 0) !== 1 || (int)($post['visible'] ?? 0) !== 1 || !empty($post['attachments']) || !empty($post['attachmentcount'])
        || !empty($post['subject_extra'])
        || !empty($post['af_atf_slots']['post.before_body']) || !empty($post['af_atf_slots']['post.after_body'])
        || in_array((string)($post['uid'] ?? 0), explode(',', (string)($mybb->user['ignorelist'] ?? '')), true)
        || !af_adaptivethemeframework_has_thread_fields_slot()) {
        return;
    }

    // MyBB evaluates one of these two templates immediately after postbit.
    $name = ($mybb->settings['postlayout'] ?? '') === 'classic' ? 'postbit_classic' : 'postbit';
    $source = $templates->get($name, 0, 0);
    $compact = @file_get_contents(__DIR__.'/templates/postbit_structured_first.html');
    if (!is_string($source) || $source === '' || !is_string($compact) || $compact === '') { return; }
    $classic = $name === 'postbit_classic' ? @file_get_contents(__DIR__.'/templates/postbit_classic.html') : false;
    $normalize = static fn(string $html): string => trim((string)preg_replace(
        '~<!--[^{}]*?-->~s', '', str_replace("\r\n", "\n", $html)
    ));
    if (!is_string($classic) || $normalize($source) !== $normalize($classic)) {
        $master = $db->simple_select('templates', 'template', "title='".$name."' AND sid=-2", ['limit'=>1]);
        $stock = $db->fetch_field($master, 'template');
        if (!is_string($stock) || $normalize($source) !== $normalize($stock)) { return; }
    }

    // The stock fields provider needs only TID/FID. Keep the normal late
    // render when an extension may need the populated showthread context.
    $providers = array_filter($GLOBALS['af_adaptivethemeframework_components'] ?? [],
        static fn(array $component): bool => $component['slot'] === 'thread.atf_fields');
    if (array_keys($providers) !== ['advancedthreadfields::showthread_fields']) { return; }
    $fields = af_adaptivethemeframework_render_slot('thread.atf_fields',
        af_adaptivethemeframework_showthread_context($thread, (int)$fid));
    $fieldBlock = af_atf_build_display_block_for_tid_fid($tid, (int)$fid);
    $GLOBALS['af_atf_first_post_render'] = ['tid'=>$tid, 'fields'=>$fields, 'header'=>null];
    if ($fieldBlock === '' || !str_contains($fields, $fieldBlock)) { return; }

    $inlineCheck = (string)($post['inlinecheck'] ?? '');
    $modbit = (string)($post['modbit'] ?? '');
    // The compact shell has no visual postbit; keep native DOM targets in
    // the hero alongside their controls, in the same anchor/root order.
    $service = strtr($compact, [
        "{\$post['pid']}" => (string)$pid,
        "{\$post['uid']}" => (string)(int)($post['uid'] ?? 0),
        "{\$post['iplogged']}" => (string)($post['iplogged'] ?? ''),
        "{\$post['editedmsg']}" => (string)($post['editedmsg'] ?? ''),
        "{\$post['poststatus']}" => (string)($post['poststatus'] ?? ''),
        "{\$post['input_editreason']}" => (string)($post['input_editreason'] ?? ''),
    ]);
    $GLOBALS['af_atf_first_post_render']['header'] = [
        'date' => (string)($post['postdate'] ?? ''),
        'dateline' => (int)($post['dateline'] ?? 0),
        'inline' => $inlineCheck.($modbit !== $inlineCheck ? $modbit : ''),
        'actions' => (string)($post['af_atf_slots']['post.actions'] ?? ''),
        'count' => function_exists('af_atf_get_thread_display_char_count')
            ? af_atf_get_thread_display_char_count($tid, (int)$fid) : null,
        'service' => $service,
    ];
    $GLOBALS['af_atf_first_post_template'] = ['name'=>$name, 'source'=>$source];
    $templates->cache[$name] = '';
}

/** Render the first post separately after MyBB has rendered the linear page. */
function af_adaptivethemeframework_pin_first_post(): void
{
    global $db, $mybb, $thread, $fid, $page, $posts, $visibleonly_p;
    global $attachcache, $postcounter, $altbg, $hascustomtitle;

    if ((string)($mybb->settings['af_atf_pin_first_post'] ?? '0') !== '1'
        || !af_adaptivethemeframework_presentation_is_active() || (int)$page <= 1) {
        return;
    }

    $tid = (int)$thread['tid'];
    $firstPid = (int)$thread['firstpost'];
    if ($firstPid <= 0 || $firstPid === ($GLOBALS['af_atf_rendered_first_post_pid'] ?? 0)) {
        return;
    }

    if (isset($GLOBALS['af_adaptivethemeframework_components']['advancedthreadfields::showthread_fields'])
        && af_atf_build_display_block_for_tid_fid($tid, (int)$fid) !== '') {
        return;
    }

    // Showthread has applied forum/thread access and built this viewer's post
    // visibility predicate. Give build_postbit the same row shape as core.
    $query = $db->query("
        SELECT u.*, u.username AS userusername, p.*, f.*, r.reporters, eu.username AS editusername
        FROM ".TABLE_PREFIX."posts p
        LEFT JOIN ".TABLE_PREFIX."reportedcontent r ON (r.id=p.pid AND r.type='post' AND r.reportstatus != 1)
        LEFT JOIN ".TABLE_PREFIX."users u ON (u.uid=p.uid)
        LEFT JOIN ".TABLE_PREFIX."userfields f ON (f.ufid=u.uid)
        LEFT JOIN ".TABLE_PREFIX."users eu ON (eu.uid=p.edituid)
        WHERE p.pid={$firstPid} AND p.tid={$tid} AND p.fid=".(int)$fid." {$visibleonly_p}
    ");
    $firstPost = $db->fetch_array($query);
    if (!$firstPost) {
        return;
    }
    if ((int)$thread['visible'] === 0) {
        $firstPost['visible'] = 0;
    }

    // Core displays only the deletion notice in this case. Skip attachment
    // loading, while letting the native renderer choose the notice template.
    $canRenderBody = (int)$firstPost['visible'] !== -1 || is_moderator($fid, 'canviewdeleted');
    $savedAttachcache = $attachcache;
    if ($canRenderBody && (($mybb->settings['enableattachments'] == 1 && $thread['attachmentcount'] > 0)
        || is_moderator($fid, 'caneditposts'))) {
        $query = $db->simple_select('attachments', '*', "pid={$firstPid}");
        while ($attachment = $db->fetch_array($query)) {
            $attachcache[$firstPid][$attachment['aid']] = $attachment;
        }
    }

    // Core derives its post number (and first-post permissions) from these
    // globals. Retain the inline moderation count for the displayed checkbox.
    [$savedPage, $savedCounter, $savedAltbg, $savedCustomTitle] = [$page, $postcounter, $altbg, $hascustomtitle];
    $page = 1;
    $postcounter = 0;
    $altbg = '';
    try {
        $posts = build_postbit($firstPost) . $posts;
    } finally {
        [$page, $postcounter, $altbg, $hascustomtitle] = [$savedPage, $savedCounter, $savedAltbg, $savedCustomTitle];
        $attachcache = $savedAttachcache;
        af_adaptivethemeframework_restore_first_post_template();
    }
}

/** Compose the thread owner's identity independently of the visible replies and their masks. */
function af_adaptivethemeframework_thread_author(array $thread, ?array $firstPost = null): string
{
    $uid = (int)($thread['uid'] ?? 0);
    $user = $uid > 0 ? get_user($uid) : [];
    $name = htmlspecialchars_uni((string)($user['username'] ?? $thread['username'] ?? ''));
    $identity = $user ? build_profile_link($name, $uid) : $name;
    $avatar = ['uid' => $uid, 'username' => (string)($user['username'] ?? ''), 'af_atf_primary_avatar' => ''];
    if ($user && function_exists('af_aa_studio_postbit_avatar')) {
        af_aa_studio_postbit_avatar($avatar);
    }
    if ($avatar['af_atf_primary_avatar'] === '') {
        $image = $user ? format_avatar($user['avatar'] ?? '', $user['avatardimensions'] ?? '', '36x36') : [];
        $src = $image['image'] ?? htmlspecialchars_uni(af_adaptivethemeframework_default_avatar_url());
        $avatar['af_atf_primary_avatar'] = '<img src="'.$src.'" alt="" width="36" height="36" loading="lazy">';
    }
    $pid = (int)($thread['firstpost'] ?? 0);
    $url = $pid > 0 ? get_post_link($pid, (int)$thread['tid']).'#pid'.$pid : '';
    $created = $firstPost['dateline'] ?? (int)($thread['dateline'] ?? 0);
    $date = $firstPost['date'] ?? my_date('relative', $created);
    $permalink = $url !== '' ? '<a class="atf-thread__original" href="'.$url.'" title="Первое сообщение" aria-label="Первое сообщение">#1</a>' : '';
    $identityHtml = '<div class="atf-thread__author-avatar">'.$avatar['af_atf_primary_avatar'].'</div>'
        .'<span class="atf-thread__author-name">'.$identity.'</span>';
    if ($firstPost === null) {
        return '<div class="post_head atf-post__topbar atf-thread__author"><div class="atf-thread__author-identity">'
            .$identityHtml.'<time class="atf-thread__author-date" datetime="'.gmdate('c', $created).'">'.$date.'</time></div>'
            .'<div class="atf-thread__author-original">'.$permalink.'</div></div>';
    }

    $count = $firstPost['count'];
    $formatted = $count === null ? null : (function_exists('my_number_format')
        ? (string)my_number_format($count) : number_format($count, 0, '.', ' '));
    return '<div class="atf-thread__author atf-thread__author-meta atf-post__meta-line">'
        .'<div class="atf-thread__author-identity">'.$identityHtml.'</div>'
        .$firstPost['inline'].'<span class="atf-post__permalink">'.$permalink.'</span>'
        .'<time class="post_date atf-post__date" datetime="'.gmdate('c', $created).'">'
        .'<i class="fa-solid fa-calendar-days" aria-hidden="true"></i> '.$date.'</time>'
        .af_adaptivethemeframework_post_meta_actions($formatted, $firstPost['actions'])
        .'</div>'.$firstPost['service'];
}

/** Compose the showthread shell after core has prepared all native values. */
function af_adaptivethemeframework_compose_showthread(): void
{
    global $thread, $fid, $header, $posts, $quickreply, $moderationoptions, $pollbox,
           $multipage, $printthread, $sendthread, $addremovesubscription, $addpoll, $usersbrowsing;
    global $atf_thread_breadcrumbs, $atf_thread_meta, $atf_thread_fields, $atf_thread_banner_frame,
           $atf_thread_before_posts, $atf_thread_after_posts, $atf_thread_toolbar_actions, $atf_thread_before_quick_reply;

    if (!is_array($thread)) {
        return;
    }
    $atf_thread_banner_frame = af_atf_component_frame('thread-banner');
    $quickreply = str_replace('<!--atf-thread-editor-frame-->', af_atf_component_frame('thread-editor'), (string)$quickreply);
    af_adaptivethemeframework_compose_thread_browsers();
    $printthread = af_adaptivethemeframework_thread_tool((string)$printthread, '<path d="M7 8V3h10v5M7 17H4V9h16v8h-3M7 14h10v7H7zM17 11h.01"/>');
    $sendthread = af_adaptivethemeframework_thread_tool((string)$sendthread, '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 6 9 7 9-7"/>');
    $addremovesubscription = af_adaptivethemeframework_thread_tool((string)$addremovesubscription, '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>');
    $addpoll = af_adaptivethemeframework_thread_tool((string)$addpoll, '<path d="M4 21V10h4v11M10 21V3h4v18M16 21V7h4v14"/>');
    // The stock header contains the same late-bound token. Move it rather than
    // duplicating the breadcrumb trail in the ATF shell.
    $header = str_replace('<navigation>', '', (string)$header);
    $context = af_adaptivethemeframework_showthread_context($thread, (int)$fid, [
        // parse_page() expands this native token after the showthread template
        // is evaluated, so the slot receives the final MyBB breadcrumb trail.
        'breadcrumbs_html' => '<navigation>',
        'posts_html' => (string)($posts ?? ''),
        'quickreply_html' => (string)($quickreply ?? ''),
        'moderation_html' => (string)($moderationoptions ?? ''),
        'poll_html' => (string)($pollbox ?? ''),
        'thread_tools_html' => (string)($printthread ?? '') . (string)($sendthread ?? '')
            . (string)($addremovesubscription ?? '') . (string)($addpoll ?? ''),
        'pagination_html' => (string)($multipage ?? ''),
    ]);

    $atf_thread_breadcrumbs = af_adaptivethemeframework_render_slot('thread.breadcrumbs', $context);
    $atf_thread_meta = af_adaptivethemeframework_render_slot('thread.meta', $context);
    af_adaptivethemeframework_restore_first_post_template();
    $tid = (int)$context['tid'];
    $first = $GLOBALS['af_atf_first_post_render'] ?? [];
    $first = ($first['tid'] ?? null) === $tid ? $first : [];
    $atf_thread_fields = $first['fields'] ?? af_adaptivethemeframework_render_slot('thread.atf_fields', $context);
    $pid = (int)($thread['firstpost'] ?? 0);
    $fallback = $GLOBALS['af_atf_first_post_fields'][$tid] ?? null;
    $fieldBlock = function_exists('af_atf_build_display_block_for_tid_fid') && $atf_thread_fields !== ''
        ? af_atf_build_display_block_for_tid_fid($tid, (int)$fid) : '';
    if ($fieldBlock !== '' && af_adaptivethemeframework_has_thread_fields_slot() && str_contains($atf_thread_fields, $fieldBlock)) {
        $atf_thread_fields .= af_adaptivethemeframework_thread_author($thread, $first['header'] ?? null);
        $fallbackHtml = '<!--af-atf-first-post-'.$pid.'-->'.$fieldBlock;
        if (empty($first['header']) && $fallback !== null && $fallback['pid'] === $pid && $fallback['fallback'] === $fallbackHtml) {
            // Only deduplicate the marked fields when the full postbit was retained.
            $posts = str_replace($fallbackHtml, '', (string)$posts);
            $context['posts_html'] = $posts;
        }
    }
    $atf_thread_before_posts = af_adaptivethemeframework_render_slot('thread.before_posts', $context);
    $atf_thread_after_posts = af_adaptivethemeframework_render_slot('thread.after_posts', $context);
    $atf_thread_before_quick_reply = af_adaptivethemeframework_render_slot('thread.before_quick_reply', $context);
    $atf_thread_toolbar_actions = af_adaptivethemeframework_render_slot('thread.toolbar_actions', $context);
}

/** Remove the table cell owned by a stock child template, retaining its body. */
function af_adaptivethemeframework_topic_cell_content(string $html): string
{
    if (preg_match('~^\s*<td\b[^>]*>(.*)</td>\s*$~is', $html, $match)) {
        return (string)$match[1];
    }
    return $html;
}

/** Render a query-free native avatar when no optional avatar provider exists. */
function af_adaptivethemeframework_lastposter_avatar_fallback(int $uid, string $username = ''): string
{
    $avatar = htmlspecialchars_uni(af_adaptivethemeframework_default_avatar_url());
    $name = htmlspecialchars_uni($username);
    $image = '<img src="'.$avatar.'" alt="'.$name.'" loading="lazy">';
    if ($uid <= 0) {
        return $image;
    }
    $url = function_exists('get_profile_link') ? get_profile_link($uid) : 'member.php?action=profile&amp;uid='.$uid;
    return '<a href="'.htmlspecialchars_uni((string)$url).'">'.$image.'</a>';
}

/** The owned forumdisplay template owns the single late-bound navigation token. */
function af_adaptivethemeframework_compose_forumdisplay(): void
{
    global $header;
    $header = str_replace('<navigation>', '', (string)$header);
}

/** Compose forumdisplay-only values consumed by the owned topic-card seed. */
function af_adaptivethemeframework_compose_thread_card(): void
{
    global $thread, $fid, $rating, $modbit;

    if (!is_array($thread)) {
        return;
    }
    $context = af_adaptivethemeframework_thread_card_context($thread, (int)$fid);
    $thread['atf_meta_chips'] = af_adaptivethemeframework_render_slot('thread.meta_chips', $context);
    $thread['atf_lastposter_avatar'] = af_adaptivethemeframework_render_slot('thread.lastposter_avatar', $context);

    // The stock rating and moderation child templates are <td> elements. The
    // card is deliberately not a restyled table row, so retain their complete
    // controls/content while dropping only that obsolete outer table cell.
    $thread['atf_rating'] = af_adaptivethemeframework_topic_cell_content((string)($rating ?? ''));
    $thread['atf_modbit'] = af_adaptivethemeframework_topic_cell_content((string)($modbit ?? ''));
}

/** Shared document assets for both MyBB output_page and AF buffered HTML. */
function af_adaptivethemeframework_pre_output(string &$page): void
{
    if (defined('IN_ADMINCP') || af_should_skip_preoutput()
        || stripos($page, '</head>') === false || stripos($page, '<body') === false) return;

    if (strpos($page, 'data-atf-preferences-bootstrap') === false && !headers_sent()) {
        header('Vary: Cookie', false);
        $cachePolicy = af_atf_visual_family_live_preview() !== null ? 'private, no-store' : 'private, no-cache';
        header('Cache-Control: '.$cachePolicy, false);
    }
    af_adaptivethemeframework_inject_page_settings($page);
    // Blocking head bootstrap resolves guest storage before any postbit is parsed.
    // Server state is also carried directly by the body for JS-disabled accounts.
    if (stripos($page, '</head>') !== false && strpos($page, 'data-atf-preferences-bootstrap') === false) {
        af_atf_inject_forum_style($page);
        $bootstrap = af_adaptivethemeframework_preferences_asset(true);
        $page = preg_replace_callback('~</head>~i', static fn() => $bootstrap.'</head>', $page, 1);
        $state = af_adaptivethemeframework_presentation_preferences()['postbit_sidebar_hidden'] ? 'hidden' : 'visible';
        $page = preg_replace('~<body\b(?![^>]*data-atf-postbit-sidebar)~i', '<body data-atf-postbit-sidebar="'.$state.'"', $page, 1);
    }
    if (!str_contains($page, 'class="atf-frame-library"')) {
        $page = (string)preg_replace_callback('~<body\b[^>]*>~i',
            static fn(array $match): string => $match[0].af_adaptivethemeframework_frame_library(), $page, 1);
    }
    // AF's buffered fallback does not visit the late MyBB output hook.
    if (($GLOBALS['plugins']->current_hook ?? '') !== 'pre_output_page') {
        $script = defined('THIS_SCRIPT') ? THIS_SCRIPT : '';
        af_adaptivethemeframework_promote_native_shell($page, $script);
        if ($script !== 'index.php') af_atf_place_public_header($page);
    }
}

function af_atf_visual_document_assets(string &$page): void
{
    if (defined('IN_ADMINCP') || af_should_skip_preoutput() || stripos($page, '</head>') === false) return;
    require_once __DIR__.'/src/Runtime/ScriptAssets.php';
    global $db;
    if (defined('THIS_SCRIPT') && !str_contains($page,'data-atf-trusted-script')) {
        $trusted = \ATF\Runtime\ScriptAssets::tags($db, basename(THIS_SCRIPT,'.php'));
        if ($trusted !== '') $page = (string)preg_replace_callback('~</head>~i', static fn(): string => $trusted.'</head>', $page, 1);
    }
    if (!af_atf_visual_api_enabled()) return;
    require_once __DIR__.'/src/Runtime/VisualAssets.php';
    if (!\ATF\Runtime\VisualAssets::enabled()) return;
    global $lang;
    af_load_addon_lang('adaptivethemeframework', false);
    $tags = \ATF\Runtime\VisualAssets::document(af_atf_active_visual_family(),
        array_keys($GLOBALS['af_atf_visual_rendered'] ?? []), $page);
    if ($tags !== '') $page = (string)preg_replace_callback('~</head>~i', static fn(): string => $tags.'</head>', $page, 1);
}

/** Decorate existing shell and navigation after the AF output providers. */
function af_adaptivethemeframework_mark_page(string &$page): void
{
    if (stripos($page, '</head>') === false || stripos($page, '<body') === false || af_should_skip_preoutput()) {
        if (function_exists('af_fastnews_trace_public_header') && af_is_addon_enabled('fastnews')) {
            af_fastnews_trace_public_header([
                'page_context'=>'excluded', 'visibility'=>'excluded', 'slot'=>'unchecked',
                'render'=>'skipped', 'publication'=>'unchecked', 'placement_reason'=>'route_or_response_excluded',
            ]);
        }
        return;
    }
    af_adaptivethemeframework_pre_output($page);
    $script = defined('THIS_SCRIPT') ? (string)THIS_SCRIPT : '';
    if ($script === 'index.php') af_adaptivethemeframework_decorate_index($page);
    if ($script === 'showthread.php' && af_atf_visual_api_enabled()) {
        require_once __DIR__.'/src/Components/VisualContract.php';
        $page = \ATF\Components\VisualContract::markNative($page,'~<nav class="navigation atf-breadcrumbs"[^>]*>~',
            \ATF\Components\VisualContract::BREADCRUMBS);
        $page = \ATF\Components\VisualContract::markNative($page,'~<form\b[^>]*\bid="quick_reply_form"[^>]*>~','atf.thread.editor');
        $page = \ATF\Components\VisualContract::markNative($page,'~<aside class="af-acs-card"[^>]*>~','atf.acs.combat-result');
    }
    if ($script === 'forumdisplay.php' && af_atf_visual_api_enabled()) {
        require_once __DIR__.'/src/Components/VisualContract.php';
        require_once __DIR__.'/src/Runtime/Panel.php';
        $rules = \ATF\Runtime\Panel::document()['policies']['forum'] ?? [];
        $forum = $GLOBALS['foruminfo'] ?? [];
        if ($rules && !empty($forum['fid'])) {
            require_once __DIR__.'/src/Families/VisualPolicy.php';
            $target = (($forum['type'] ?? '') === 'c' ? 'category:' : 'forum:').(int)$forum['fid'];
            $page = \ATF\Families\VisualPolicy::forumDisplay($page,$rules,$target,\ATF\Families\VisualPolicy::forumTargets(),
                [\ATF\Runtime\Panel::class,'forumAsset'],'af_atf_component_frame');
        }
        $page = \ATF\Components\VisualContract::markNative($page,
            '~<article class="atf-topic-card atf-card [^"]*" data-thread-id="[1-9][0-9]*"[^>]*>~',
            \ATF\Components\VisualContract::TOPIC_CARD);
    }
    if (!preg_match('~<body\b[^>]*\bdata-af-layout=(["\'])content-only\1~i', $page)) {
        af_adaptivethemeframework_promote_native_shell($page, $script);
        if ($script !== 'index.php') af_atf_place_public_header($page);
        af_adaptivethemeframework_decorate_pun($page);
        af_adaptivethemeframework_decorate_navigation($page);
        if (af_atf_visual_api_enabled() && af_is_addon_enabled('advancedmenu')) {
            require_once __DIR__.'/src/Components/VisualContract.php';
            $page = \ATF\Components\VisualContract::markNative($page, '~<div class="af-am-rail">~',
                \ATF\Components\VisualContract::MENU_RAIL);
        }
    } elseif ($script !== 'index.php') {
        af_atf_place_public_header($page);
    }
    if (in_array($script, ['index.php', 'forumdisplay.php'], true) && strpos($page, '<atf-forum-avatar') !== false) {
        $page = (string)preg_replace_callback(
        '~<atf-forum-avatar\s+fid="(\d+)"\s+uid="(\d+)"></atf-forum-avatar>~',
        static function (array $match) use ($script): string {
            $avatar = af_adaptivethemeframework_render_slot(
                'forum.lastposter_avatar',
                [
                    'fid' => (int)$match[1],
                    'lastposteruid' => (int)$match[2],
                    'lastposter' => '',
                    'avatar_variant' => $script === 'index.php' ? 'forum-card' : '',
                ]
            );
            return $avatar !== ''
                ? $avatar
                : af_adaptivethemeframework_lastposter_avatar_fallback((int)$match[2]);
        },
        $page
        );
    }

    // Preserve an optional provider verbatim, or replace the server-only
    // marker with the native fallback before HTML reaches the browser.
    if ($script === 'forumdisplay.php' && strpos($page, '<atf-thread-avatar') !== false) {
        $page = (string)preg_replace_callback(
        '~(<div class="atf-topic-card__avatar">)(.*?)(<atf-thread-avatar\s+uid="(\d+)"></atf-thread-avatar>)(</div>)~is',
        static function (array $match): string {
            $provided = trim((string)$match[2]);
            $avatar = $provided !== ''
                ? $provided
                : af_adaptivethemeframework_lastposter_avatar_fallback((int)$match[4]);
            return $match[1].$avatar.$match[5];
        },
        $page
        );
    }

    // The nested stock avatar template remains MyBB-owned. Normalize only an
    // image already rendered inside our card viewport; this adds no lookup,
    // permission decision, or dependency on another addon's DOM.
    if ($script === 'memberlist.php' && strpos($page, 'atf-user-card__avatar') !== false) {
        $fallback = htmlspecialchars_uni(af_adaptivethemeframework_default_avatar_url());
        $page = (string)preg_replace_callback(
            '~(<div class="atf-user-card__avatar">)(.*?)(</div>)~is',
            static function (array $match) use ($fallback): string {
                $image = trim($match[2]);
                if ($image === '' || stripos($image, '<img') === false) {
                    $image = '<img class="atf-user-card__image" src="'.$fallback.'" alt="" loading="lazy">';
                } else {
                    $image = (string)preg_replace('~\s+alt=("[^"]*"|\'[^\']*\')~i', '', $image, 1);
                    $image = (string)preg_replace(
                        '~<img\b~i',
                        '<img alt="" onerror="this.onerror=null;this.src=\''.$fallback.'\'"',
                        $image,
                        1
                    );
                }
                return $match[1].$image.$match[3];
            },
            $page
        );
    }

    if ($page === '') return;
    // Owned seeds already carry body classes and an explicit footer position.
    // Resolve one literal marker after all late providers have prepared data.
    $marker = '<atf-footer-placement></atf-footer-placement>';
    $position = strpos($page, $marker);
    if ($position !== false) {
        $footer = af_adaptivethemeframework_render_footer(
            $script === 'showthread.php' && strpos($page, 'class="atf-post') !== false,
            $page
        );
        $page = substr_replace($page, $footer, $position, strlen($marker));
        return;
    }
    // A repeated invocation on an owned response is entirely inert.
    $bodyStart = stripos($page, '<body');
    if ($bodyStart === false) return;
    $bodyEnd = strpos($page, '>', $bodyStart);
    if ($bodyEnd === false) return;
    $body = substr($page, $bodyStart, $bodyEnd - $bodyStart + 1);
    if (strpos($body, 'data-atf-owned') !== false) return;
    if (strpos($page, 'id="atf-footer-composition"') === false) {
        $position = strripos($page, '</body');
        if ($position !== false) $page = substr_replace($page,
            af_adaptivethemeframework_render_footer($script === 'showthread.php' && strpos($page, 'class="atf-post') !== false, $page),
            $position, 0);
    }
}

/** Detect real providers/triggers, including lazy providers outside footer slots. */
function af_adaptivethemeframework_has_modal_surface(string $html): bool
{
    if ($html === '' || (strpos($html, 'data-') === false
        && strpos($html, 'af-') === false && strpos($html, 'af_') === false && strpos($html, 'atf-modal-') === false)) return false;
    // One guarded presence check, no transformation. An alternation avoids
    // scanning a large post body separately for each lazy provider marker.
    return (bool)preg_match('~data-(?:afcs-(?:open|sheet|application)|af-(?:apui-modal|shop-modal|balance-modal|kb-status-(?:modal|open))|atf-modal-trigger)|atf-modal-(?:dialog|overlay)|af-am-(?:drawer-shell|navigation)|af_(?:aas|aam)_modal|af-(?:wanted-modal-(?:host|backdrop)|kb-(?:modal-host|chip|insert)|character-sheet-modal-host|atf-kb-modal-backdrop|inv-support-modal|buy-now|checkout)~', $html);
}

/** Shared host for the public modal providers and the isolated Studio document. */
function af_atf_modal_host_markup(string $content, bool $preview = false): string
{
    $attributes = $preview && defined('IN_ADMINCP')
        ? ' data-atf-component="atf.modal.host" data-atf-state="default" data-atf-size="default"'
        : af_atf_surface_attributes('atf.modal.host');
    return '<div id="atf-global-modal-host" class="atf-global-modal-host"'.$attributes
        .' data-atf-modal-host aria-live="polite">'.$content.'</div>';
}

/** Single canonical footer, shared by owned seeds and the legacy fallback. */
function af_adaptivethemeframework_render_footer(bool $hasPosts = false, string $page = ''): string
{
    $context = ['script' => defined('THIS_SCRIPT') ? (string)THIS_SCRIPT : '',
        'uid' => (int)($GLOBALS['mybb']->user['uid'] ?? 0)];
    $components = af_adaptivethemeframework_render_slot('footer.components', $context);
    $modals = af_adaptivethemeframework_render_slot('footer.modals', $context);
    $hasModalRuntime = trim($modals) !== ''
        || af_adaptivethemeframework_has_modal_surface($components)
        || af_adaptivethemeframework_has_modal_surface($page);
    $bburl = rtrim((string)($GLOBALS['mybb']->settings['bburl'] ?? ''), '/');
    $assetBase = $bburl . '/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/';
    $version = '?v=' . rawurlencode(AF_ADAPTIVETHEMEFRAMEWORK_VERSION);
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $scripts = strpos($page, 'presentation-preferences.js') === false ? af_adaptivethemeframework_preferences_asset() : '';
    $modalFrame = '';
    if ($hasModalRuntime) {
        if (af_atf_visual_api_enabled()) {
            $GLOBALS['af_atf_visual_native_rendered']['atf.modal.host'] = AF_ADAPTIVETHEMEFRAMEWORK_ID;
        }
        if (!str_contains($page, 'class="atf-frame-library"')) {
            $modalFrame = af_adaptivethemeframework_frame_library();
        }
        foreach (['modal', 'drawer'] as $role) {
            $modalFrame .= '<template id="atf-'.$role.'-frame-template">'.af_atf_component_frame($role).'</template>';
        }
        static $manifest = null;
        if ($manifest === null) $manifest = require __DIR__ . '/manifest.php';
        foreach ($manifest['theme_stylesheets'] as $source) {
            if (($source['id'] ?? '') === 'surface_modals') {
                $styleDecision = function_exists('af_theme_stylesheet_delivery_decision')
                    ? af_theme_stylesheet_delivery_decision(AF_ADAPTIVETHEMEFRAMEWORK_ID, (string)$source['file'])
                    : ['include_file' => true, 'theme_href' => ''];
                $styleHref = !empty($styleDecision['use_theme_stylesheet'])
                    ? (string)($styleDecision['theme_href'] ?? '')
                    : $assetBase . $source['file'] . $version;
                if ($styleHref !== '') {
                    $scripts .= '<link rel="stylesheet" href="' . $escape($styleHref) . '">' . "\n";
                }
                break;
            }
        }
        $scripts .= '<script src="' . $escape($assetBase . 'assets/adaptivethemeframework.modals.js?v=' . rawurlencode(AF_ADAPTIVETHEMEFRAMEWORK_VERSION)) . '" defer></script>' . "\n";
    }
    if ($hasPosts) {
        $scripts .= '<script src="' . $escape($assetBase . 'assets/adaptivethemeframework.postbit-sticky.js?v=' . rawurlencode(AF_ADAPTIVETHEMEFRAMEWORK_VERSION)) . '" defer></script>' . "\n";
    }
    return "\n<div id=\"atf-footer-composition\" class=\"atf-footer-composition\" data-atf-footer-components>"
        . $components . "</div>\n"
        . af_atf_modal_host_markup($modals) . "\n" . $modalFrame . $scripts;
}

/** The core ModCP entry gate; section predicates deliberately build on it. */
function af_adaptivethemeframework_modcp_can_access(): bool
{
    global $mybb;
    return defined('THIS_SCRIPT') && THIS_SCRIPT === 'modcp.php'
        && is_object($mybb) && (int)($mybb->user['uid'] ?? 0) > 0
        && (int)($mybb->usergroup['canmodcp'] ?? 0) === 1;
}

/** Record a malformed data provider without making the moderator panel fail. */
function af_adaptivethemeframework_modcp_navigation_error(string $provider, string $key, string $reason): bool
{
    $message = sprintf('ATF ModCP navigation provider %s (%s) rejected: %s', $provider ?: 'unknown', $key ?: 'unknown', $reason);
    $GLOBALS['af_adaptivethemeframework_modcp_navigation_errors'][] = $message;
    if (function_exists('error_log')) error_log($message);
    return false;
}

/** Register one typed, data-only ModCP destination. */
function af_adaptivethemeframework_modcp_register_navigation_provider(array $item): bool
{
    $provider = strtolower(trim((string)($item['provider'] ?? '')));
    $key = strtolower(trim((string)($item['key'] ?? '')));
    $parent = strtolower(trim((string)($item['parent'] ?? '')));
    $allowed = ['provider','key','parent','route','label','weight','visibility','active','contextual','children'];
    if (array_diff(array_keys($item), $allowed)) return af_adaptivethemeframework_modcp_navigation_error($provider, $key, 'unsupported field');
    if (!preg_match('~^[a-z][a-z0-9_]*$~', $provider) || !preg_match('~^[a-z][a-z0-9_.-]*$~', $key)) return af_adaptivethemeframework_modcp_navigation_error($provider, $key, 'invalid provider or key');
    if (isset($GLOBALS['af_adaptivethemeframework_modcp_navigation'][$key])) return af_adaptivethemeframework_modcp_navigation_error($provider, $key, 'duplicate key');
    if ($parent !== '' && !isset($GLOBALS['af_adaptivethemeframework_modcp_navigation'][$parent])) return af_adaptivethemeframework_modcp_navigation_error($provider, $key, 'unknown parent');
    $route = $item['route'] ?? null;
    if (!is_array($route) || ($route['script'] ?? '') !== 'modcp.php' || !is_array($route['query'] ?? [])) return af_adaptivethemeframework_modcp_navigation_error($provider, $key, 'invalid route');
    foreach ($route['query'] as $name => $value) {
        if (!is_string($name) || !preg_match('~^[a-z][a-z0-9_]*$~i', $name) || (!is_scalar($value) && $value !== null)) return af_adaptivethemeframework_modcp_navigation_error($provider, $key, 'invalid query');
    }
    if (!preg_match('~^[a-z][a-z0-9_]*$~', (string)($item['label'] ?? ''))) return af_adaptivethemeframework_modcp_navigation_error($provider, $key, 'label must be a language key');
    if (!is_bool($item['visibility'] ?? null) && !is_callable($item['visibility'] ?? null)) return af_adaptivethemeframework_modcp_navigation_error($provider, $key, 'invalid visibility');
    if (!is_callable($item['active'] ?? null)) return af_adaptivethemeframework_modcp_navigation_error($provider, $key, 'invalid active resolver');
    $item += ['weight' => 100, 'contextual' => false, 'children' => []];
    if (!is_array($item['children'])) return af_adaptivethemeframework_modcp_navigation_error($provider, $key, 'children must be definitions');
    $children = $item['children']; unset($item['children']);
    $item['provider']=$provider; $item['key']=$key; $item['parent']=$parent; $item['weight']=(int)$item['weight'];
    $GLOBALS['af_adaptivethemeframework_modcp_navigation'][$key]=$item;
    foreach ($children as $childKey => $child) {
        if (!is_array($child)) return af_adaptivethemeframework_modcp_navigation_error($provider, (string)$childKey, 'child is not a definition');
        $child += ['provider'=>$provider, 'key'=>(string)$childKey, 'parent'=>$key];
        if (!af_adaptivethemeframework_modcp_register_navigation_provider($child)) return false;
    }
    return true;
}

/** Seed native sections with visibility callbacks backed by core-built state. */
function af_adaptivethemeframework_modcp_seed_navigation(): void
{
    if (!empty($GLOBALS['af_adaptivethemeframework_modcp_navigation_seeded'])) return;
    $GLOBALS['af_adaptivethemeframework_modcp_navigation_seeded'] = true;
    $entry=static fn(): bool => af_adaptivethemeframework_modcp_can_access();
    $cap=static fn(string $name, ?string $count=null): callable => static function() use ($name,$count): bool {
        global $mybb;
        if (!af_adaptivethemeframework_modcp_can_access() || empty($mybb->usergroup[$name])) return false;
        return !empty($mybb->usergroup['issupermod']) || $count === null || (int)($GLOBALS[$count] ?? 0) > 0;
    };
    $def=static function(string $key,string $parent,array $query,string $label,int $weight,callable $visible,callable $active,bool $contextual=false): void {
        af_adaptivethemeframework_modcp_register_navigation_provider(['provider'=>'mybb','key'=>$key,'parent'=>$parent,'route'=>['script'=>'modcp.php','query'=>$query],'label'=>$label,'weight'=>$weight,'visibility'=>$visible,'active'=>$active,'contextual'=>$contextual,'children'=>[]]);
    };
    $is=static fn(array $actions): callable => static fn(array $r): bool => in_array($r['action'],$actions,true);
    $def('overview','',[],'atf_modcp_nav_overview',10,$entry,$is(['','do_modnotes']));
    $reports=$cap('canmanagereportedcontent','numreportedposts');
    $def('reports','',['action'=>'reports'],'atf_modcp_nav_reports',20,$reports,$is(['reports','do_reports','allreports']));
    $def('reports.open','reports',['action'=>'reports'],'atf_modcp_nav_open',10,$reports,$is(['reports','do_reports']));
    $def('reports.all','reports',['action'=>'allreports'],'atf_modcp_nav_all',20,$reports,$is(['allreports']));
    $queue=$cap('canmanagemodqueue','atf_modcp_any_queue_scope');
    $GLOBALS['atf_modcp_any_queue_scope']=(int)($GLOBALS['nummodqueuethreads']??0)+(int)($GLOBALS['nummodqueueposts']??0)+(int)($GLOBALS['nummodqueueattach']??0);
    $def('queue','',['action'=>'modqueue'],'atf_modcp_nav_queue',30,$queue,$is(['modqueue','do_modqueue']));
    foreach ([['threads','nummodqueuethreads',31],['posts','nummodqueueposts',32],['attachments','nummodqueueattach',33]] as [$type,$count,$weight]) {
        $visible=static function() use ($count,$type): bool { global $mybb; return af_adaptivethemeframework_modcp_can_access() && !empty($mybb->usergroup['canmanagemodqueue']) && (!empty($mybb->usergroup['issupermod']) || (int)($GLOBALS[$count]??0)>0) && ($type!=='attachments' || !empty($mybb->settings['enableattachments'])); };
        $def('queue.'.$type,'queue',['action'=>'modqueue','type'=>$type],'atf_modcp_nav_'.$type,$weight,$visible,static fn(array $r): bool => in_array($r['action'],['modqueue','do_modqueue'],true)&&$r['queue_type']===$type);
    }
    $users=$cap('caneditprofiles');
    $def('users','',['action'=>'finduser'],'atf_modcp_nav_users',40,$users,$is(['finduser','editprofile','do_editprofile']));
    $def('users.find','users',['action'=>'finduser'],'atf_modcp_nav_find_user',10,$users,$is(['finduser']));
    $def('users.edit','users',['action'=>'editprofile','uid'=>'{uid}'],'atf_modcp_nav_edit_profile',20,static fn(array $r): bool => $users($r)&&$r['uid']>0&&in_array($r['action'],['editprofile','do_editprofile'],true),static fn(array $r): bool => in_array($r['action'],['editprofile','do_editprofile'],true)&&$r['uid']>0,true);
    $warnings=$cap('canviewwarnlogs'); $def('warnings','',['action'=>'warninglogs'],'atf_modcp_nav_warnings',50,$warnings,$is(['warninglogs'])); $def('warnings.log','warnings',['action'=>'warninglogs'],'atf_modcp_nav_log',10,$warnings,$is(['warninglogs']));
    $bans=$cap('canbanusers'); $def('bans','',['action'=>'banning'],'atf_modcp_nav_bans',60,$bans,$is(['banning','liftban','banuser','do_banuser']));
    $def('bans.list','bans',['action'=>'banning'],'atf_modcp_nav_ban_list',10,$bans,$is(['banning','liftban']));
    $def('bans.add','bans',['action'=>'banuser'],'atf_modcp_nav_add_ban',20,$bans,static fn(array $r): bool => in_array($r['action'],['banuser','do_banuser'],true)&&$r['uid']===0);
    $def('bans.edit','bans',['action'=>'banuser','uid'=>'{uid}'],'atf_modcp_nav_edit_ban',30,static fn(array $r): bool => $bans($r)&&$r['uid']>0&&in_array($r['action'],['banuser','do_banuser'],true),static fn(array $r): bool => in_array($r['action'],['banuser','do_banuser'],true)&&$r['uid']>0,true);
    $ips=$cap('canuseipsearch'); $def('iptools','',['action'=>'ipsearch'],'atf_modcp_nav_ip_tools',70,$ips,$is(['ipsearch','iplookup'])); $def('iptools.search','iptools',['action'=>'ipsearch'],'atf_modcp_nav_ip_search',10,$ips,$is(['ipsearch','iplookup']));
    $ann=$cap('canmanageannounce','numannouncements'); $def('announcements','',['action'=>'announcements'],'atf_modcp_nav_announcements',80,$ann,$is(['announcements','new_announcement','do_new_announcement','edit_announcement','do_edit_announcement','delete_announcement','do_delete_announcement']));
    $def('announcements.list','announcements',['action'=>'announcements'],'atf_modcp_nav_announcement_list',10,$ann,$is(['announcements','delete_announcement','do_delete_announcement']));
    $announcementScope=static function(array $r) use ($ann): bool { global $mybb; return $ann($r) && (($r['fid']===-1 && !empty($mybb->usergroup['issupermod'])) || ($r['fid']>0 && function_exists('is_moderator') && is_moderator($r['fid'],'canmanageannouncements'))); };
    $def('announcements.add','announcements',['action'=>'new_announcement','fid'=>'{fid}'],'atf_modcp_nav_add_announcement',20,$announcementScope,$is(['new_announcement','do_new_announcement']));
    $def('announcements.edit','announcements',['action'=>'edit_announcement','aid'=>'{aid}'],'atf_modcp_nav_edit_announcement',30,static fn(array $r): bool => $ann($r)&&$r['aid']>0&&in_array($r['action'],['edit_announcement','do_edit_announcement'],true),static fn(array $r): bool => in_array($r['action'],['edit_announcement','do_edit_announcement'],true)&&$r['aid']>0,true);
    $logs=$cap('canviewmodlogs','nummodlogs'); $def('modlogs','',['action'=>'modlogs'],'atf_modcp_nav_modlogs',90,$logs,$is(['modlogs']));
}

/** Normalize action and typed request values solely for rendering/active state. */
function af_adaptivethemeframework_modcp_route_context(array $context=[]): array
{
    global $mybb;
    $value=static fn(string $key) => array_key_exists($key,$context) ? $context[$key] : (is_object($mybb) ? ($mybb->input[$key]??'') : ($_REQUEST[$key]??''));
    $action=(string)$value('action'); $type=(string)$value('type');
    if ($action==='do_modqueue') {
        $found=[]; foreach (['threads','posts','attachments'] as $candidate) if (is_array($value($candidate)) && $value($candidate)!==[]) $found[]=$candidate;
        $type=count($found)===1 ? $found[0] : '';
    }
    if (!in_array($type,['threads','posts','attachments'],true)) $type='';
    $integer=static fn($raw): int => filter_var($raw,FILTER_VALIDATE_INT)!==false ? (int)$raw : 0;
    return ['script'=>strtolower(basename((string)($context['script']??(defined('THIS_SCRIPT')?THIS_SCRIPT:'')))),'action'=>$action,'queue_type'=>$type,'uid'=>max(0,$integer($value('uid'))),'aid'=>max(0,$integer($value('aid'))),'fid'=>$integer($value('fid'))];
}

/** Resolve visible items and one deepest active key; unknown actions stay neutral. */
function af_adaptivethemeframework_modcp_navigation(array $context=[]): array
{
    af_adaptivethemeframework_modcp_seed_navigation(); $route=af_adaptivethemeframework_modcp_route_context($context); $items=[];$matches=[];
    if ($route['script']!=='modcp.php' || !af_adaptivethemeframework_modcp_can_access()) return ['items'=>[],'current'=>'','route'=>$route];
    foreach (($GLOBALS['af_adaptivethemeframework_modcp_navigation']??[]) as $key=>$item) {
        try {$visible=is_callable($item['visibility'])?(bool)$item['visibility']($route,$item):$item['visibility']===true;} catch(Throwable $e){af_adaptivethemeframework_modcp_navigation_error($item['provider'],$key,'visibility failed: '.$e->getMessage());$visible=false;}
        if(!$visible)continue; $items[$key]=$item;
        try {if((bool)$item['active']($route,$item))$matches[$key]=substr_count($key,'.')+1;} catch(Throwable $e){af_adaptivethemeframework_modcp_navigation_error($item['provider'],$key,'active failed: '.$e->getMessage());}
    }
    arsort($matches);$current=(string)(array_key_first($matches)??'');
    foreach($items as $key=>&$item){$item['current']=$key===$current;$item['is_active']=$item['current']||($current!==''&&str_starts_with($current,$key.'.'));}unset($item);
    uasort($items,static fn($a,$b)=>[$a['weight'],$a['key']]<=>[$b['weight'],$b['key']]);
    return ['items'=>$items,'current'=>$current,'route'=>$route];
}

function af_adaptivethemeframework_render_modcp_navigation(string $level,array $context=[]): string
{
    $navigation=af_adaptivethemeframework_modcp_navigation($context);
    if($level==='local' && $navigation['current']==='') return '';
    $parent=$navigation['current']===''?'':explode('.',$navigation['current'],2)[0];$links='';
    foreach($navigation['items'] as $item){if(($level==='global'&&$item['parent']!=='')||($level==='local'&&$item['parent']!==$parent))continue;
        $query=$item['route']['query'];foreach($query as &$v){if($v==='{uid}')$v=$navigation['route']['uid'];elseif($v==='{aid}')$v=$navigation['route']['aid'];elseif($v==='{fid}')$v=$navigation['route']['fid'];}unset($v);
        $url='modcp.php'.($query?'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986):'');$label=af_adaptivethemeframework_ucp_label($item['label']);
        $links.='<li class="atf-ucp-navigation__item'.($item['is_active']?' is-active':'').'"><a href="'.htmlspecialchars_uni($url).'"'.($item['current']?' aria-current="page"':'').'><span>'.$label.'</span></a></li>';
    }
    if($links==='')return '';$label=$level==='global'?'atf_modcp_navigation':'atf_modcp_section_navigation';
    return '<nav class="atf-ucp-navigation atf-ucp-navigation--'.$level.' atf-modcp-navigation atf-modcp-navigation--'.$level.'" aria-label="'.af_adaptivethemeframework_ucp_label($label).'"><ul>'.$links.'</ul></nav>';
}

/** Materialize the shell after core has calculated every scoped-forum count. */
function af_adaptivethemeframework_compose_modcp_shell(): void
{
    global $lang;
    if(!af_adaptivethemeframework_modcp_can_access())return;
    if (is_object($lang)) $lang->load('advancedfunctionality_adaptivethemeframework');
    // Seeding happens during global.php, before modcp.php derives these counts;
    // refresh the aggregate consumed by the Queue parent now.
    $GLOBALS['atf_modcp_any_queue_scope']=(int)($GLOBALS['nummodqueuethreads']??0)+(int)($GLOBALS['nummodqueueposts']??0)+(int)($GLOBALS['nummodqueueattach']??0);
    $navigation=af_adaptivethemeframework_modcp_navigation();$route=$navigation['route'];
    $titles=[''=>'atf_modcp_nav_overview','do_modnotes'=>'atf_modcp_nav_overview','reports'=>'atf_modcp_nav_reports','do_reports'=>'atf_modcp_nav_reports','allreports'=>'atf_modcp_nav_all','modqueue'=>'atf_modcp_nav_queue','do_modqueue'=>'atf_modcp_nav_queue','finduser'=>'atf_modcp_nav_find_user','editprofile'=>'atf_modcp_nav_edit_profile','do_editprofile'=>'atf_modcp_nav_edit_profile','warninglogs'=>'atf_modcp_nav_warnings','ipsearch'=>'atf_modcp_nav_ip_search','iplookup'=>'atf_modcp_nav_ip_search','banning'=>'atf_modcp_nav_ban_list','liftban'=>'atf_modcp_nav_ban_list','banuser'=>'atf_modcp_nav_add_ban','do_banuser'=>'atf_modcp_nav_add_ban','announcements'=>'atf_modcp_nav_announcement_list','new_announcement'=>'atf_modcp_nav_add_announcement','do_new_announcement'=>'atf_modcp_nav_add_announcement','edit_announcement'=>'atf_modcp_nav_edit_announcement','do_edit_announcement'=>'atf_modcp_nav_edit_announcement','delete_announcement'=>'atf_modcp_nav_announcement_list','do_delete_announcement'=>'atf_modcp_nav_announcement_list','modlogs'=>'atf_modcp_nav_modlogs'];
    if(in_array($route['action'],['banuser','do_banuser'],true)&&$route['uid']>0)$titles[$route['action']]='atf_modcp_nav_edit_ban';
    $titleKey=$titles[$route['action']]??'atf_modcp_title';$context=['route'=>$route,'active_key'=>$navigation['current']];
    $GLOBALS['atf_modcp_title']=is_object($lang)?(string)($lang->{$titleKey}??$lang->modcp??''):'';
    $GLOBALS['atf_modcp_global_navigation']=af_adaptivethemeframework_render_slot('modcp.global_navigation',$context);
    $GLOBALS['atf_modcp_local_navigation']=af_adaptivethemeframework_render_slot('modcp.local_navigation',$context);
    foreach(['notice','actions','before_content','after_content'] as $slot)$GLOBALS['atf_modcp_'.$slot]=af_adaptivethemeframework_render_slot('modcp.'.$slot,$context);
}

/** Semantic icons accepted from UCP navigation providers. */
function af_adaptivethemeframework_ucp_icon_tokens(): array
{
    return ['home', 'user', 'sliders', 'shield', 'users', 'bookmark', 'file', 'envelope', 'bell'];
}

/** Record one bad provider definition without making the User CP unavailable. */
function af_adaptivethemeframework_ucp_navigation_error(string $provider, string $key, string $reason): bool
{
    $message = sprintf('ATF UCP navigation provider %s (%s) rejected: %s', $provider ?: 'unknown', $key ?: 'unknown', $reason);
    $GLOBALS['af_adaptivethemeframework_ucp_navigation_errors'][] = $message;
    if (function_exists('error_log')) error_log($message);
    return false;
}

/** Validate and register one data-only UCP navigation item. */
function af_adaptivethemeframework_ucp_register_navigation_provider(array $item): bool
{
    $provider = strtolower(trim((string)($item['provider'] ?? '')));
    $key = strtolower(trim((string)($item['key'] ?? '')));
    $parent = strtolower(trim((string)($item['parent'] ?? '')));
    $allowedFields = ['key','parent','route','label','icon','weight','visibility','active','children','provider','badge','external','meta'];
    if (array_diff(array_keys($item), $allowedFields)) {
        return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'unsupported field');
    }
    if (!preg_match('~^[a-z][a-z0-9_]*$~', $provider) || !preg_match('~^[a-z][a-z0-9_.-]*$~', $key)) {
        return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'invalid provider or key');
    }
    if (isset($GLOBALS['af_adaptivethemeframework_ucp_navigation'][$key])) {
        return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'duplicate key');
    }
    if ($parent !== '' && !isset($GLOBALS['af_adaptivethemeframework_ucp_navigation'][$parent])) {
        return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'unknown parent');
    }
    $route = $item['route'] ?? null;
    $scripts = ['usercp.php', 'private.php', 'member.php'];
    if (!is_array($route) || !in_array($route['script'] ?? '', $scripts, true)) {
        return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'invalid script');
    }
    $query = $route['query'] ?? [];
    if (!is_array($query)) return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'invalid query structure');
    foreach ($query as $name => $value) {
        if (!is_string($name) || !preg_match('~^[a-z][a-z0-9_]*$~i', $name) || (!is_scalar($value) && $value !== null)) {
            return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'invalid query structure');
        }
    }
    $label = $item['label'] ?? '';
    if (!is_string($label) || !preg_match('~^[a-z][a-z0-9_]*$~', $label)) {
        return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'label must be a language key');
    }
    $icon = (string)($item['icon'] ?? '');
    if ($icon !== '' && !in_array($icon, af_adaptivethemeframework_ucp_icon_tokens(), true)) {
        return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'invalid icon token');
    }
    $visibility = $item['visibility'] ?? true;
    if (!is_bool($visibility) && !is_callable($visibility)) {
        return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'invalid visibility callback');
    }
    $active = $item['active'] ?? [];
    if (!is_array($active) && !is_callable($active)) {
        return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'invalid active resolver');
    }
    if (is_array($active)) {
        foreach (['scripts', 'actions'] as $field) {
            if (isset($active[$field]) && (!is_array($active[$field]) || array_filter($active[$field], 'is_string') !== $active[$field])) {
                return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'invalid active resolver');
            }
        }
        if (isset($active['context']) && !is_callable($active['context'])) {
            return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'invalid active context');
        }
    }
    if (isset($item['children']) && !is_array($item['children'])) {
        return af_adaptivethemeframework_ucp_navigation_error($provider, $key, 'children must be definitions');
    }
    $children = $item['children'] ?? [];
    unset($item['children']);
    $item += ['weight' => 100, 'badge' => null, 'external' => false, 'meta' => []];
    $item['key'] = $key; $item['parent'] = $parent; $item['provider'] = $provider;
    $item['route'] = ['script' => $route['script'], 'query' => $query];
    $item['weight'] = (int)$item['weight']; $item['children'] = [];
    $GLOBALS['af_adaptivethemeframework_ucp_navigation'][$key] = $item;
    if ($parent !== '') $GLOBALS['af_adaptivethemeframework_ucp_navigation'][$parent]['children'][] = $key;
    foreach ($children as $childKey => $child) {
        if (!is_array($child)) { af_adaptivethemeframework_ucp_navigation_error($provider, (string)$childKey, 'child is not a definition'); continue; }
        $child['key'] = isset($child['key']) ? $child['key'] : $key . '.' . $childKey;
        $child['parent'] = $key; $child['provider'] = $provider;
        af_adaptivethemeframework_ucp_register_navigation_provider($child);
    }
    return true;
}

function af_adaptivethemeframework_ucp_can_access(): bool
{
    global $mybb;
    return (int)($mybb->user['uid'] ?? 0) > 0 && !empty($mybb->usergroup['canusercp']);
}
function af_adaptivethemeframework_ucp_signature_visible(): bool
{
    global $mybb;
    return !empty($mybb->usergroup['canusesig'])
        && ((int)($mybb->usergroup['canusesigxposts'] ?? 0) === 0
            || (int)($mybb->user['postnum'] ?? 0) >= (int)$mybb->usergroup['canusesigxposts']);
}

/** Seed the immutable MyBB hierarchy. Addons can safely register after this call. */
function af_adaptivethemeframework_ucp_seed_navigation(): void
{
    if (!empty($GLOBALS['af_adaptivethemeframework_ucp_navigation_seeded'])) return;
    $GLOBALS['af_adaptivethemeframework_ucp_navigation_seeded'] = true;
    $access = 'af_adaptivethemeframework_ucp_can_access';
    $def = static function(string $key, string $parent, string $script, array $query, string $label, string $icon, int $weight, $visibility, array $actions): void {
        af_adaptivethemeframework_ucp_register_navigation_provider(compact('key','parent','label','icon','weight','visibility') + [
            'provider'=>'mybb', 'route'=>['script'=>$script,'query'=>$query],
            'active'=>['scripts'=>[$script], 'actions'=>$actions], 'children'=>[],
        ]);
    };
    $def('overview','', 'usercp.php',[], 'atf_ucp_nav_overview','home',10,$access,['','do_notepad']);
    $def('profile','', 'usercp.php',['action'=>'profile'], 'atf_ucp_nav_profile','user',20,$access,['profile','do_profile','avatar','do_avatar','changename','do_changename','editsig','do_editsig']);
    $def('profile.edit','profile','usercp.php',['action'=>'profile'],'ucp_nav_edit_profile','user',10,$access,['profile','do_profile']);
    // The route is a native MyBB UCP surface. Keep it discoverable in the
    // profile navigation and let MyBB enforce the actual avatar restrictions
    // when the page is opened.
    $def('profile.avatar','profile','usercp.php',['action'=>'avatar'],'ucp_nav_change_avatar','user',20,$access,['avatar','do_avatar']);
    $def('profile.username','profile','usercp.php',['action'=>'changename'],'atf_ucp_nav_username','user',30,static function(): bool { global $mybb; return af_adaptivethemeframework_ucp_can_access() && (int)($mybb->usergroup['canchangename'] ?? 0) !== 0; },['changename','do_changename']);
    $def('profile.signature','profile','usercp.php',['action'=>'editsig'],'ucp_nav_edit_sig','file',40,'af_adaptivethemeframework_ucp_signature_visible',['editsig','do_editsig']);
    $def('profile.public','profile','member.php',['action'=>'profile','uid'=>'{uid}'],'atf_ucp_nav_public_profile','user',50,$access,[]);
    $GLOBALS['af_adaptivethemeframework_ucp_navigation']['profile.public']['external'] = true;
    $def('preferences','', 'usercp.php',['action'=>'options'],'atf_ucp_nav_preferences','sliders',30,$access,['options','do_options']);
    $def('preferences.general','preferences','usercp.php',['action'=>'options'],'atf_ucp_nav_general_preferences','sliders',10,$access,['options','do_options']);
    $def('security','', 'usercp.php',['action'=>'password'],'atf_ucp_nav_security','shield',40,$access,['password','do_password','email','do_email']);
    $def('security.password','security','usercp.php',['action'=>'password'],'atf_ucp_nav_password','shield',10,$access,['password','do_password']);
    $def('security.email','security','usercp.php',['action'=>'email'],'atf_ucp_nav_email','envelope',20,$access,['email','do_email']);
    $def('social','', 'usercp.php',['action'=>'editlists'],'atf_ucp_nav_social','users',50,$access,['editlists','do_editlists','acceptrequest','declinerequest','cancelrequest','usergroups']);
    $def('social.lists','social','usercp.php',['action'=>'editlists'],'atf_ucp_nav_buddy_ignore','users',10,$access,['editlists','do_editlists','acceptrequest','declinerequest','cancelrequest']);
    $def('social.groups','social','usercp.php',['action'=>'usergroups'],'atf_ucp_nav_group_memberships','users',20,$access,['usergroups']);
    $def('subscriptions','', 'usercp.php',['action'=>'subscriptions'],'atf_ucp_nav_subscriptions','bookmark',60,$access,['subscriptions','do_subscriptions','forumsubscriptions','addsubscription','do_addsubscription','removesubscription','removesubscriptions']);
    $subscriptionContext = static function(array $route, array $item): bool {
        $action=$route['action']; if (!in_array($action,['addsubscription','do_addsubscription','removesubscription','removesubscriptions'],true)) return true;
        $type=$route['type']; $tid=$route['tid']; $fid=$route['fid'];
        return $item['key']==='subscriptions.forums'
            ? ($type==='forum' && $fid>0 && $tid===0)
            : (in_array($type, ['', 'thread'], true) && $tid>0 && $fid===0);
    };
    af_adaptivethemeframework_ucp_register_navigation_provider(['provider'=>'mybb','key'=>'subscriptions.threads','parent'=>'subscriptions','route'=>['script'=>'usercp.php','query'=>['action'=>'subscriptions']],'label'=>'atf_ucp_nav_threads','icon'=>'bookmark','weight'=>10,'visibility'=>$access,'active'=>['scripts'=>['usercp.php'],'actions'=>['subscriptions','do_subscriptions','addsubscription','do_addsubscription','removesubscription','removesubscriptions'],'context'=>$subscriptionContext],'children'=>[]]);
    af_adaptivethemeframework_ucp_register_navigation_provider(['provider'=>'mybb','key'=>'subscriptions.forums','parent'=>'subscriptions','route'=>['script'=>'usercp.php','query'=>['action'=>'forumsubscriptions']],'label'=>'atf_ucp_nav_forums','icon'=>'bookmark','weight'=>20,'visibility'=>$access,'active'=>['scripts'=>['usercp.php'],'actions'=>['forumsubscriptions','addsubscription','do_addsubscription','removesubscription','removesubscriptions'],'context'=>$subscriptionContext],'children'=>[]]);
    $def('content','', 'usercp.php',['action'=>'drafts'],'atf_ucp_nav_content','file',70,$access,['drafts','do_drafts','attachments','do_attachments']);
    $def('content.drafts','content','usercp.php',['action'=>'drafts'],'atf_ucp_nav_drafts','file',10,$access,['drafts','do_drafts']);
    $def('content.attachments','content','usercp.php',['action'=>'attachments'],'atf_ucp_nav_attachments','file',20,static function(): bool { global $mybb; return af_adaptivethemeframework_ucp_can_access() && !empty($mybb->settings['enableattachments']); },['attachments','do_attachments']);
    $def('messages','', 'private.php',[], 'atf_ucp_nav_messages','envelope',80,static function(): bool { global $mybb; return (int)($mybb->user['uid']??0)>0 && !empty($mybb->settings['enablepms']) && !empty($mybb->usergroup['canusepms']); },[]);
    foreach (($GLOBALS['af_adaptivethemeframework_pending_ucp_navigation'] ?? []) as $pending) {
        if (is_array($pending)) af_adaptivethemeframework_ucp_register_navigation_provider($pending);
    }
    unset($GLOBALS['af_adaptivethemeframework_pending_ucp_navigation']);
}

/** Normalize request input to the small typed context used by active rules. */
function af_adaptivethemeframework_ucp_route_context(array $context = []): array
{
    global $mybb;
    $input = static function(string $key) use ($context, $mybb) { return array_key_exists($key,$context) ? $context[$key] : (is_object($mybb) ? $mybb->get_input($key) : ($_REQUEST[$key] ?? '')); };
    return ['script'=>strtolower(basename((string)($context['script'] ?? (defined('THIS_SCRIPT') ? THIS_SCRIPT : '')))),
        'action'=>(string)$input('action'), 'type'=>(string)$input('type'),
        'tid'=>max(0,(int)$input('tid')), 'fid'=>max(0,(int)$input('fid'))];
}

/** Return visible data with exactly one deepest current item and active ancestors. */
function af_adaptivethemeframework_ucp_navigation(array $context = []): array
{
    af_adaptivethemeframework_ucp_seed_navigation(); $route=af_adaptivethemeframework_ucp_route_context($context);
    $items=[]; $matches=[];
    foreach (($GLOBALS['af_adaptivethemeframework_ucp_navigation']??[]) as $key=>$item) {
        try { $visible=is_callable($item['visibility']) ? (bool)call_user_func($item['visibility'],$route,$item) : $item['visibility']===true; }
        catch (Throwable $e) { af_adaptivethemeframework_ucp_navigation_error($item['provider'],$key,'visibility failed: '.$e->getMessage()); $visible=false; }
        if (!$visible) continue;
        $items[$key]=$item; $rule=$item['active']; $matched=false;
        try {
            if (is_callable($rule)) $matched=(bool)$rule($route,$item);
            else $matched=in_array($route['script'],$rule['scripts']??[$item['route']['script']],true)
                && in_array($route['action'],$rule['actions']??[],true)
                && (!isset($rule['context']) || $rule['context']($route,$item));
        } catch (Throwable $e) { af_adaptivethemeframework_ucp_navigation_error($item['provider'],$key,'active resolver failed: '.$e->getMessage()); }
        if ($matched) $matches[$key]=substr_count($key,'.')+1;
    }
    if ($route['script']==='private.php' && isset($items['messages'])) $matches['messages']=1;
    arsort($matches); $current=(string)(array_key_first($matches)??'');
    foreach ($items as $key=>&$item) { $item['current']=$key===$current; $item['is_active']=$item['current'] || ($current!=='' && str_starts_with($current,$key.'.')); }
    unset($item);
    uasort($items,static fn($a,$b)=>[$a['weight'],$a['key']]<=>[$b['weight'],$b['key']]);
    return ['items'=>$items,'current'=>$current,'route'=>$route];
}

function af_adaptivethemeframework_ucp_label(string $label): string
{
    global $lang; $value=(is_object($lang) && isset($lang->{$label})) ? (string)$lang->{$label} : $label;
    return htmlspecialchars_uni($value);
}
function af_adaptivethemeframework_ucp_url(array $item): string
{
    global $mybb; $query=$item['route']['query'];
    foreach ($query as &$value) if ($value==='{uid}') $value=(int)($mybb->user['uid']??0); unset($value);
    $base=rtrim((string)($mybb->settings['bburl']??''),'/').'/'.$item['route']['script'];
    return htmlspecialchars_uni($base.($query ? '?'.http_build_query($query,'','&',PHP_QUERY_RFC3986) : ''));
}

/** Render either stable Level 1 domains or children of its active domain. */
function af_adaptivethemeframework_render_ucp_navigation(string $level, array $context = []): string
{
    $navigation=af_adaptivethemeframework_ucp_navigation($context); $items=$navigation['items']; $parent='';
    if ($level==='local' && $navigation['current']!=='') $parent=explode('.',$navigation['current'],2)[0];
    $links='';
    foreach ($items as $item) {
        if (($level==='global' && $item['parent']!=='') || ($level==='local' && $item['parent']!==$parent)) continue;
        $classes=['atf-ucp-navigation__item']; if ($item['is_active']) $classes[]='is-active';
        $attrs=$item['current'] ? ' aria-current="page"' : '';
        if (!empty($item['external'])) $attrs.=' rel="external"';
        $badge=$item['badge'];
        try { if (is_callable($badge)) $badge=$badge($context,$item); }
        catch (Throwable $e) { af_adaptivethemeframework_ucp_navigation_error($item['provider'],$item['key'],'badge failed: '.$e->getMessage()); $badge=null; }
        $badge=($badge===null||$badge==='') ? '' : '<span class="atf-ucp-navigation__badge">'.htmlspecialchars_uni((string)$badge).'</span>';
        $icon=$item['icon']==='' ? '' : '<span class="atf-ucp-navigation__icon" data-icon="'.htmlspecialchars_uni($item['icon']).'" aria-hidden="true"></span>';
        $links.='<li class="'.implode(' ',$classes).'"><a href="'.af_adaptivethemeframework_ucp_url($item).'"'.$attrs.'>'.$icon.'<span>'.af_adaptivethemeframework_ucp_label($item['label']).'</span>'.$badge.'</a></li>';
    }
    if ($links==='') return '';
    $label=$level==='global' ? 'atf_ucp_navigation' : 'atf_ucp_section_navigation';
    return '<nav class="atf-ucp-navigation atf-ucp-navigation--'.$level.'" aria-label="'.af_adaptivethemeframework_ucp_label($label).'"><ul>'.$links.'</ul></nav>';
}

/** The public, compatibility-audited slot catalogue. */
function af_adaptivethemeframework_slots(): array
{
    return [
        'studio.preview',
        'profile.hero', 'profile.navigation', 'profile.forum_info', 'profile.quick_links', 'profile.extra', 'profile.stats',
        'profile.character_sheet', 'profile.rewards', 'profile.application', 'profile.timeline',
        'profile.activity', 'profile.balance', 'profile.post_counter',
        'profile.before_content', 'profile.main', 'profile.after_content',
        'post.author.identity', 'post.author.meta', 'post.author.profile_actions', 'post.author.profile_fields',
        'post.author.rail', 'post.author.plaque', 'post.author.character', 'post.author.character_name',
        'post.post_counter', 'post.before_body', 'post.after_body', 'post.actions',
        'thread.breadcrumbs', 'thread.meta', 'thread.atf_fields',
        'thread.before_posts', 'thread.after_posts', 'thread.before_quick_reply', 'thread.toolbar_actions',
        'forum.lastposter_avatar',
        'thread.lastposter_avatar', 'thread.meta_chips',
        'modcp.global_navigation', 'modcp.local_navigation',
        'modcp.before_content', 'modcp.after_content', 'modcp.notice', 'modcp.actions',
        'header.primary_navigation', 'header.secondary_navigation',
        'header.user_navigation', 'header.assets', 'footer.components',
        'footer.modals',
        'pm.navigation', 'pm.quota', 'pm.notice', 'pm.pagination',
        'pm.actions', 'pm.content', 'pm.before_content', 'pm.after_content',
        'ucp.global_navigation', 'ucp.local_navigation',
        'ucp.before_content', 'ucp.content', 'ucp.after_content',
        'ucp.notice', 'ucp.actions',
        'userlist.before_list', 'userlist.card.meta',
        'userlist.card.actions', 'userlist.after_list',
    ];
}

/** Stable provider identity; placement is intentionally not part of it. */
function af_adaptivethemeframework_component_identity(string $owner, string $key): string
{
    return strtolower(trim($owner)) . '::' . strtolower(trim($key));
}

/**
 * Register one server-rendered component.
 *
 * Required fields: owner, key, slot and a callable renderer (or static html).
 * Optional fields: sortorder, visibility, context, legacy, legacy_position and
 * assets (owner callback preparing permitted assets before the parent template).
 * `legacy` is an explicit value/callback, not a DOM marker lookup. This permits
 * a temporary dual render while an addon migrates its old template variable.
 */
function af_adaptivethemeframework_register_component(array $component): bool
{
    $owner = strtolower(trim((string)($component['owner'] ?? '')));
    $key = strtolower(trim((string)($component['key'] ?? '')));
    $slot = strtolower(trim((string)($component['slot'] ?? '')));
    if (!preg_match('~^[a-z][a-z0-9_]*$~', $owner)
        || !preg_match('~^[a-z][a-z0-9_.-]*$~', $key)
        || !in_array($slot, af_adaptivethemeframework_slots(), true)) {
        return false;
    }
    // Metadata for a native owner surface has no slot output.
    $native = $slot === 'studio.preview' && ($component['visibility'] ?? null) === false
        && (($component['atf_visual_v1']['criticality'] ?? null) === 'protected'
            || (($component['atf_visual_v1']['id'] ?? null) === $key && class_exists(\ATF\Components\VisualContract::class, false)
                && \ATF\Components\VisualContract::permitsNativePresentation($key,$owner,$component['native_source'] ?? null)))
        && is_callable($component['native_source'] ?? null);
    if (!$native && !is_callable($component['renderer'] ?? null) && !array_key_exists('html', $component)) {
        return false;
    }

    $identity = af_adaptivethemeframework_component_identity($owner, $key);
    if (isset($GLOBALS['af_adaptivethemeframework_components'][$identity])) {
        return false;
    }

    $component = array_merge([
        'sortorder' => 100,
        'visibility' => true,
        'context' => [],
        'legacy' => null,
        'legacy_position' => 'after',
    ], $component);
    $component['owner'] = $owner;
    $component['key'] = $key;
    $component['slot'] = $slot;
    $component['sortorder'] = (int)$component['sortorder'];
    $component['identity'] = $identity;
    $component['legacy_position'] = $component['legacy_position'] === 'before' ? 'before' : 'after';
    $GLOBALS['af_adaptivethemeframework_components'][$identity] = $component;
    unset($GLOBALS['af_adaptivethemeframework_prepared_slots']);
    $GLOBALS['af_adaptivethemeframework_component_memo'] = [];
    return true;
}

function af_adaptivethemeframework_owner_is_enabled(string $owner): bool
{
    if (in_array($owner, ['mybb', AF_ADAPTIVETHEMEFRAMEWORK_ID], true)) {
        return true;
    }
    if (function_exists('af_is_addon_enabled')) {
        return af_is_addon_enabled($owner);
    }
    global $mybb;
    $setting = 'af_' . $owner . '_enabled';
    return !isset($mybb->settings[$setting]) || (string)$mybb->settings[$setting] === '1';
}

function af_adaptivethemeframework_component_matches_context(array $component, array $context): bool
{
    $rule = $component['context'] ?? [];
    if (is_callable($rule)) {
        return (bool)$rule($context, $component);
    }
    if (!is_array($rule)) {
        return false;
    }
    foreach ($rule as $name => $expected) {
        if (!array_key_exists($name, $context)) {
            return false;
        }
        $allowed = is_array($expected) ? $expected : [$expected];
        if (!in_array($context[$name], $allowed, true)) {
            return false;
        }
    }
    return true;
}

/** @return array<string, mixed> */
function af_adaptivethemeframework_components_for_slot(string $slot, array $context = []): array
{
    static $knownSlots = null;
    if ($knownSlots === null) $knownSlots = array_fill_keys(af_adaptivethemeframework_slots(), true);
    if (!isset($knownSlots[$slot])) return [];
    $registryCount = count($GLOBALS['af_adaptivethemeframework_components'] ?? []);
    if (!isset($GLOBALS['af_adaptivethemeframework_prepared_slots'])
        || ($GLOBALS['af_adaptivethemeframework_prepared_count'] ?? -1) !== $registryCount) {
        $prepared = [];
        foreach (($GLOBALS['af_adaptivethemeframework_components'] ?? []) as $identity => $component) {
            $visible = $component['visibility'];
            if (!is_callable($visible) && ((!is_bool($visible) && !is_int($visible)) || !$visible)) continue;
            // Request-only callbacks opt into one evaluation. Post-dependent
            // visibility/context callbacks always keep their per-post contract.
            if (is_callable($visible) && ($component['visibility_scope'] ?? '') === 'request') {
                if (!array_key_exists($identity, $GLOBALS['af_adaptivethemeframework_request_visibility'] ?? [])) {
                    $GLOBALS['af_adaptivethemeframework_request_visibility'][$identity] = (bool)$visible([
                    'script' => defined('THIS_SCRIPT') ? (string)THIS_SCRIPT : '',
                    'uid' => (int)($GLOBALS['mybb']->user['uid'] ?? 0),
                    ], $component);
                }
                $component['visibility'] = $GLOBALS['af_adaptivethemeframework_request_visibility'][$identity];
                if (!$component['visibility']) continue;
            }
            $prepared[$component['slot']][$identity] = $component;
        }
        foreach ($prepared as &$components) uasort($components, static fn(array $a, array $b): int =>
            [$a['sortorder'], $a['identity']] <=> [$b['sortorder'], $b['identity']]);
        unset($components);
        $GLOBALS['af_adaptivethemeframework_prepared_slots'] = $prepared;
        $GLOBALS['af_adaptivethemeframework_prepared_count'] = $registryCount;
    }
    $result = [];
    foreach (($GLOBALS['af_adaptivethemeframework_prepared_slots'][$slot] ?? []) as $identity => $component) {
        if (!af_adaptivethemeframework_owner_is_enabled($component['owner'])) continue;
        $visible = $component['visibility'];
        if (is_callable($visible) && !$visible($context, $component)) continue;
        if (!af_adaptivethemeframework_component_matches_context($component, $context)) continue;
        $result[$identity] = $component;
    }
    return $result;
}

function af_adaptivethemeframework_render_value($value, array $context, array $component): string
{
    return (string)(is_callable($value) ? $value($context, $component) : ($value ?? ''));
}

/** Render all eligible components in deterministic order. */
function af_adaptivethemeframework_render_slot(string $slot, array $context = []): string
{
    if ($slot === 'ucp.global_navigation') {
        return af_adaptivethemeframework_render_ucp_navigation('global', $context);
    }
    if ($slot === 'ucp.local_navigation') {
        return af_adaptivethemeframework_render_ucp_navigation('local', $context);
    }
    if ($slot === 'modcp.global_navigation') {
        return af_adaptivethemeframework_render_modcp_navigation('global', $context);
    }
    if ($slot === 'modcp.local_navigation') {
        return af_adaptivethemeframework_render_modcp_navigation('local', $context);
    }
    $html = '';
    foreach (af_adaptivethemeframework_components_for_slot($slot, $context) as $component) {
        $html .= af_adaptivethemeframework_render_component($component, $context);
    }
    return $html;
}

/** Render one eligible provider with its existing assets, memo and Legacy contract. */
function af_adaptivethemeframework_render_component(array $component, array $context): string
{
    $memoKey = null;
    if (is_callable($component['memo_key'] ?? null)) {
        $key = $component['memo_key']($context, $component);
        if (is_scalar($key)) $memoKey = $component['identity'] . ':' . (string)$key;
    }
    if ($memoKey !== null && array_key_exists($memoKey, $GLOBALS['af_adaptivethemeframework_component_memo'] ?? [])) {
        return $GLOBALS['af_adaptivethemeframework_component_memo'][$memoKey];
    }
    $rendered = array_key_exists('html', $component)
        ? (string)$component['html']
        : af_adaptivethemeframework_render_value($component['renderer'], $context, $component);
    // Let the content owner prepare its permitted Theme/File assets while
    // the UserCP parent still has not evaluated {$headerinclude}. Empty or
    // ineligible providers must not load their editor runtime.
    if (trim($rendered) !== '' && is_callable($component['assets'] ?? null)) {
        $component['assets']($context, $component);
    }
    $legacy = af_adaptivethemeframework_render_value($component['legacy'], $context, $component);
    $output = $component['legacy_position'] === 'before'
        ? $legacy . $rendered
        : $rendered . $legacy;
    if ($memoKey !== null) $GLOBALS['af_adaptivethemeframework_component_memo'][$memoKey] = $output;
    return $output;
}

/** Whether another addon may hand its data DTO to the ATF presentation layer. */
function af_adaptivethemeframework_presentation_is_active(): bool
{
    global $mybb;
    return is_object($mybb)
        && (string)($mybb->settings['af_adaptivethemeframework_enabled'] ?? '0') === '1';
}

/**
 * Render the AAS-owned account-list DTO. AAS remains the route, query and
 * privacy owner; this function deliberately receives no database object.
 */
function af_adaptivethemeframework_render_userlist(array $page): string
{
    $e = static fn($value): string => htmlspecialchars_uni((string)$value);
    $filters = (array)($page['filters'] ?? []); $labels = (array)($filters['labels'] ?? []);
    $selected = static fn(string $actual, string $expected): string => $actual === $expected ? ' selected="selected"' : '';
    $checked = static fn(string $actual, string $expected): string => $actual === $expected ? ' checked="checked"' : '';
    $controls = '<form action="'.$e($filters['action'] ?? 'userlist.php').'" method="get" class="atf-card atf-userlist__filters">'
        .'<h2>'.$e($labels['title'] ?? '').'</h2><div class="atf-form-grid">'
        .'<label>'.$e($labels['username'] ?? '').'<input type="text" class="textbox" name="username" value="'.$e($filters['username'] ?? '').'"></label>'
        .'<label>'.$e($labels['match'] ?? '').'<select name="username_match"><option value="begins"'.$selected((string)($filters['username_match'] ?? ''),'begins').'>'.$e($labels['begins'] ?? '').'</option><option value="contains"'.$selected((string)($filters['username_match'] ?? ''),'contains').'>'.$e($labels['contains'] ?? '').'</option><option value="exact"'.$selected((string)($filters['username_match'] ?? ''),'exact').'>'.$e($labels['exact'] ?? '').'</option></select></label>'
        .'<label>'.$e($labels['sort'] ?? '').'<select name="sort">';
    foreach (['username','regdate','lastvisit','postnum','threadnum','reputation'] as $sortKey) {
        $labelKey = ['username'=>'sort_username','regdate'=>'sort_regdate','lastvisit'=>'sort_last','postnum'=>'sort_posts','threadnum'=>'sort_threads','reputation'=>'sort_reputation'][$sortKey];
        $controls .= '<option value="'.$sortKey.'"'.$selected((string)($filters['sort'] ?? ''),$sortKey).'>'.$e($labels[$labelKey] ?? '').'</option>';
    }
    $controls .= '</select></label><label>'.$e($labels['perpage'] ?? '').'<input type="number" name="perpage" min="1" max="500" value="'.max(1,(int)($filters['perpage'] ?? 20)).'"></label></div>'
        .'<div class="atf-form-actions"><span>'.$e($labels['order'] ?? '').'</span><label><input type="radio" name="order" value="ascending"'.$checked((string)($filters['order'] ?? ''),'ascending').'>ASC</label><label><input type="radio" name="order" value="descending"'.$checked((string)($filters['order'] ?? ''),'descending').'>DESC</label><button type="submit" class="button">'.$e($labels['show'] ?? '').'</button><a class="button" href="userlist.php">'.$e($labels['reset'] ?? '').'</a></div></form>';
    $letterData = (array)($page['letters'] ?? []); $letters = '<nav class="atf-userlist__letters" aria-label="'.$e($letterData['label'] ?? '').'">';
    $common = '&amp;sort='.rawurlencode((string)($letterData['sort'] ?? 'username')).'&amp;order='.rawurlencode((string)($letterData['order'] ?? 'ascending')).'&amp;perpage='.max(1,(int)($letterData['perpage'] ?? 20));
    foreach (range('A','Z') as $letter) $letters .= '<a href="userlist.php?letter='.$letter.$common.$e($letterData['search_query'] ?? '').'">'.$letter.'</a>';
    $letters .= '<a href="userlist.php?letter=-1'.$common.$e($letterData['search_query'] ?? '').'">'.$e($letterData['other'] ?? '').'</a><a href="userlist.php?'.ltrim($common,'&amp;').$e($letterData['search_query'] ?? '').'">'.$e($letterData['reset'] ?? '').'</a></nav>';
    $rows = '';
    foreach ((array)($page['users'] ?? []) as $user) {
        $uid = max(0, (int)($user['uid'] ?? 0));
        if ($uid === 0) continue;
        $context = ['surface'=>'aas_userlist', 'uid'=>$uid, 'user'=>$user];
        $presence = (string)($user['presence']['state'] ?? 'hidden');
        if (!in_array($presence, ['online', 'offline', 'hidden'], true)) $presence = 'hidden';
        $presenceHtml = $presence === 'online' && !empty($user['presence']['can_disclose'])
            ? '<span class="atf-user-card__online-indicator" role="img" aria-label="'.$e($user['presence']['label'] ?? $presence).'"></span>' : '';
        $master = (array)($user['master'] ?? []);
        $masterValue = !empty($master['visible'])
            ? '<a href="'.$e($master['profile_url'] ?? '').'">'.$e($master['username_raw'] ?? '').'</a>'
            : '&mdash;';
        // Keep the field structurally stable: no linked account and a
        // privacy-hidden link are intentionally indistinguishable to viewers.
        $masterHtml = '<div><dt>'.$e($page['labels']['master'] ?? '').'</dt><dd>'.$masterValue.'</dd></div>';
        $actions = af_adaptivethemeframework_render_slot('userlist.card.actions', $context);
        $rows .= '<article class="atf-card atf-user-card is-presence-'.$presence.'" data-uid="'.$uid.'"'.af_atf_surface_attributes('mybb.userlist.card').'>'
            .'<div class="atf-user-card__avatar atf-avatar">'.(string)($user['avatar']['html'] ?? '').$presenceHtml.'</div>'
            .'<div class="atf-user-card__body atf-card__body"><h2 class="atf-user-card__name atf-card__title"><a href="'.$e($user['profile_url'] ?? '').'">'.$e($user['username_raw'] ?? '').'</a></h2>'
            .'<dl class="atf-user-card__meta atf-card__metadata"><div><dt>'.$e($page['labels']['registered'] ?? '').'</dt><dd><time datetime="'.$e($user['registered_at'] ?? '').'" title="'.$e($user['registered_title'] ?? '').'">'.$e($user['registered_text'] ?? '').'</time></dd></div>'
            .'<div><dt>'.$e($page['labels']['active'] ?? '').'</dt><dd><time datetime="'.$e($user['activity_datetime'] ?? '').'" title="'.$e($user['activity_title'] ?? '').'">'.$e($user['activity_text'] ?? '').'</time></dd></div>'
            .'<div><dt>'.$e($page['labels']['posts'] ?? '').'</dt><dd>'.$e($user['post_count'] ?? 0).'</dd></div>'
            .'<div><dt>'.$e($page['labels']['threads'] ?? '').'</dt><dd>'.$e($user['thread_count'] ?? 0).'</dd></div>'
            .$masterHtml.'</dl>'
            .af_adaptivethemeframework_render_slot('userlist.card.meta', $context)
            .($actions !== '' ? '<div class="atf-user-card__actions atf-card__actions">'.$actions.'</div>' : '').'</div></article>';
    }
    if ($rows === '') $rows = '<p class="atf-empty-state">'.$e($page['empty'] ?? '').'</p>';
    $context = ['surface'=>'aas_userlist', 'user_count'=>count((array)($page['users'] ?? []))];
    return '<main class="pun atf-page-shell atf-page atf-userlist"><header class="atf-userlist__header"><h1>'.$e($page['title'] ?? '').'</h1></header>'
        .$controls.$letters
        .af_adaptivethemeframework_render_slot('userlist.before_list', $context)
        .'<section class="atf-user-grid atf-grid atf-list__items" aria-label="'.$e($page['title'] ?? '').'">'.$rows.'</section>'
        .af_adaptivethemeframework_render_slot('userlist.after_list', $context)
        .((string)($page['pagination'] ?? '') !== '' ? '<footer class="atf-list__footer">'.(string)$page['pagination'].'</footer>' : '').'</main>';
}

/**
 * Build the deliberately small context shared by future ATF thread cards.
 *
 * Providers receive values, never the complete MyBB thread/global state.  A
 * last-post pid is optional because not every forumdisplay query exposes it.
 */
function af_adaptivethemeframework_thread_card_context(array $thread, int $fid): array
{
    $context = [
        'tid' => max(0, (int)($thread['tid'] ?? 0)),
        'fid' => max(0, $fid),
        'subject' => (string)($thread['subject'] ?? ''),
        'lastposteruid' => max(0, (int)($thread['lastposteruid'] ?? 0)),
        'lastposter' => (string)($thread['lastposter'] ?? ''),
    ];
    if (isset($thread['lastpostpid']) && (int)$thread['lastpostpid'] > 0) {
        $context['lastpostpid'] = (int)$thread['lastpostpid'];
    }
    return $context;
}

function af_atf_studio_install_schema(): bool
{
    global $db;
    if (!defined('ATF_STUDIO_SCHEMA_ENABLED') || ATF_STUDIO_SCHEMA_ENABLED !== true) {
        return true;
    }
    require_once __DIR__.'/src/Infrastructure/StudioSchema.php';
    if (!is_object($db) || !\ATF\Infrastructure\StudioSchema::install($db)) return false;
    require_once __DIR__.'/src/Infrastructure/Operations.php';
    \ATF\Infrastructure\Operations::registerSettings();
    if (defined('IN_ADMINCP') && defined('ATF_CATALOG_SCHEMA_ENABLED') && ATF_CATALOG_SCHEMA_ENABLED === true) {
        require_once __DIR__.'/src/Assets/Catalog.php';
        (new \ATF\Assets\Catalog($db))->installBuiltInStyles();
    }
    require_once __DIR__.'/src/Infrastructure/Storage.php';
    try {
        if (\ATF\Infrastructure\Storage::install($db) && \ATF\Infrastructure\Storage::usesDatabase()) {
            \ATF\Infrastructure\Storage::configured()->uploadsDirectory('', true);
        }
    } catch (\Throwable $error) {
        // Storage-independent editing remains available on constrained hosts.
        error_log('[ATF] studio_storage '.$error::class);
    }
    return true;
}

// The Studio maintenance action must not acquire templates or migrate live settings.
function af_atf_studio_upgrade(): bool
{
    if (!af_atf_studio_install_schema()) return false;
    if (defined('ATF_STUDIO_SCHEMA_ENABLED') && ATF_STUDIO_SCHEMA_ENABLED === true) {
        AF_Task_Manager::requireSync('upgrade', AF_ADAPTIVETHEMEFRAMEWORK_ID, true);
    }
    return true;
}

function af_adaptivethemeframework_install(): bool
{
    af_atf_prepare_template_storage(true);
    af_adaptivethemeframework_ensure_page_settings();
    return af_atf_studio_install_schema() && af_atf_config_migrate() && af_adaptivethemeframework_schema_readiness();
}

function af_adaptivethemeframework_is_installed(): bool
{
    global $db;
    if (!is_object($db)) {
        return true;
    }
    return $db->table_exists(AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME);
}

function af_adaptivethemeframework_activate(): bool
{
    af_atf_prepare_template_storage(true);
    af_adaptivethemeframework_ensure_page_settings();
    return af_atf_studio_install_schema() && af_atf_config_migrate() && af_atf_forum_image_schema() && af_adaptivethemeframework_acquire_templates();
}

function af_adaptivethemeframework_upgrade(): bool
{
    try {
        af_atf_prepare_template_storage(true);
        af_adaptivethemeframework_ensure_ownership_schema();
    } catch (Throwable $error) {
        return af_adaptivethemeframework_activation_failure($error);
    }
    af_adaptivethemeframework_ensure_page_settings();
    return af_atf_studio_upgrade() && af_atf_config_migrate() && af_atf_forum_image_schema() && af_adaptivethemeframework_acquire_templates();
}

function af_adaptivethemeframework_deactivate(): bool
{
    try {
        af_atf_prepare_template_storage(!af_is_addon_enabled(AF_ADAPTIVETHEMEFRAMEWORK_ID));
    } catch (Throwable $error) {
        af_store_addon_lifecycle_diagnostic(AF_ADAPTIVETHEMEFRAMEWORK_ID, 'disable',
            (string)$GLOBALS['af_adaptivethemeframework_activation_stage'], $error);
        return false;
    }
    return af_adaptivethemeframework_release_templates();
}

function af_adaptivethemeframework_uninstall(): bool
{
    // Keep the ledger: conflicts contain the only durable copy of both versions.
    return af_adaptivethemeframework_release_templates();
}

function af_adaptivethemeframework_index_seed(): string
{
    $seed = @file_get_contents(AF_ADAPTIVETHEMEFRAMEWORK_BASE . 'templates/index.html');
    return is_string($seed) ? $seed : '';
}

/** @return array<string, string> ATF-owned template names and seed files. */


function af_adaptivethemeframework_checksum(string $content): string
{
    return hash('sha256', $content);
}

/**
 * Canonicalize only transport-level template whitespace for checksum proof.
 *
 * This value must never be persisted as template content.  In particular, it
 * deliberately leaves indentation, internal whitespace, comments and markup
 * untouched.
 */
function af_adaptivethemeframework_canonical_template_content(string $content): string
{
    $content = str_replace(["\r\n", "\r"], "\n", $content);
    $content = (string)preg_replace('/[ \t]+(?=\n)/', '', $content);
    return (string)preg_replace('/\n*\z/', "\n", $content);
}

function af_adaptivethemeframework_canonical_template_checksum(string $content): string
{
    return af_adaptivethemeframework_checksum(
        af_adaptivethemeframework_canonical_template_content($content)
    );
}

/**
 * Prove one very narrow recovery case after a trusted compatibility normalizer:
 * the normalized template is the ATF seed with exactly one logical line break
 * missing. This covers legacy injections whose cleanup consumed the CRLF/LF at
 * the insertion boundary, without accepting arbitrary whitespace or markup edits.
 */
function af_adaptivethemeframework_matches_compatible_boundary_newline(string $seed, string $candidate): bool
{
    $seedCanonical = af_adaptivethemeframework_canonical_template_content($seed);
    $candidateCanonical = af_adaptivethemeframework_canonical_template_content($candidate);

    if ($seedCanonical === $candidateCanonical) {
        return true;
    }

    // After EOL canonicalization, one consumed CRLF becomes exactly one missing "\n".
    if (strlen($seedCanonical) !== strlen($candidateCanonical) + 1) {
        return false;
    }

    $limit = strlen($candidateCanonical);
    $offset = 0;
    while ($offset < $limit && $seedCanonical[$offset] === $candidateCanonical[$offset]) {
        $offset++;
    }

    if (($seedCanonical[$offset] ?? '') !== "\n") {
        return false;
    }

    return substr($seedCanonical, 0, $offset)
        . substr($seedCanonical, $offset + 1)
        === $candidateCanonical;
}

/**
 * Recover the exact historical AdvancedThreadFields compose cleanup state.
 *
 * Older ATF-field cleanup used a greedy whitespace regex around
 * <!--AF_ATF_INPUT--> + {$af_atf_input_html}. When that legacy block was
 * removed after ATF had taken ownership of newthread/editpost, one or two LF
 * bytes immediately before </form> could be consumed with it. Accept only that
 * proven boundary shape; no other whitespace or markup difference is allowed.
 */
function af_adaptivethemeframework_matches_legacy_compose_cleanup(
    string $templateName,
    string $seed,
    string $candidate
): bool {
    // These are the exact fallback boundaries used by the historical
    // AdvancedThreadFields template patcher before ATF owned the templates.
    // Its revert regex wrapped marker+variable in greedy \\s*, so it could
    // consume the line break immediately adjacent to the fallback boundary.
    $boundaries = [
        'newthread' => '</form>',
        'editpost' => '</form>',
        'showthread' => '</body>',
    ];
    if (!isset($boundaries[$templateName])) {
        return false;
    }

    $seedCanonical = af_adaptivethemeframework_canonical_template_content($seed);
    $candidateCanonical = af_adaptivethemeframework_canonical_template_content($candidate);

    if ($seedCanonical === $candidateCanonical) {
        return true;
    }

    $boundary = $boundaries[$templateName];
    $boundaryPos = strpos($seedCanonical, $boundary);
    if ($boundaryPos === false) {
        return false;
    }

    // EOL canonicalization turns a consumed CRLF into one missing "\n".
    // Permit at most two logical newlines and only immediately before the
    // historical fallback boundary. No markup/text differences are accepted.
    for ($missing = 1; $missing <= 2; $missing++) {
        if (strlen($seedCanonical) !== strlen($candidateCanonical) + $missing) {
            continue;
        }

        $start = $boundaryPos - $missing;
        if ($start < 0
            || substr($seedCanonical, $start, $missing) !== str_repeat("\n", $missing)) {
            continue;
        }

        $recovered = substr($seedCanonical, 0, $start)
            . substr($seedCanonical, $boundaryPos);

        if (hash_equals(
            af_adaptivethemeframework_checksum($recovered),
            af_adaptivethemeframework_checksum($candidateCanonical)
        )) {
            return true;
        }
    }

    return false;
}

/** Return bounded, escaped byte evidence without logging the whole template. */
function af_adaptivethemeframework_byte_diff_diagnostic(string $current, string $seed): string
{
    $currentLength = strlen($current);
    $seedLength = strlen($seed);
    $limit = min($currentLength, $seedLength);
    $prefix = 0;
    while ($prefix < $limit && $current[$prefix] === $seed[$prefix]) {
        $prefix++;
    }
    $suffix = 0;
    while ($suffix < $currentLength - $prefix
        && $suffix < $seedLength - $prefix
        && $current[$currentLength - $suffix - 1] === $seed[$seedLength - $suffix - 1]) {
        $suffix++;
    }
    $before = min(64, $prefix);
    $currentWindow = substr($current, $prefix - $before, $before + min(64, $currentLength - $prefix));
    $seedWindow = substr($seed, $prefix - $before, $before + min(64, $seedLength - $prefix));
    $escape = static function (string $value): string {
        return addcslashes($value, "\0..\37\177..\377\\\"");
    };
    $hex = static function (string $value, int $offset): string {
        return $offset < strlen($value) ? sprintf('%02x', ord($value[$offset])) : 'EOF';
    };
    return 'common_prefix_length=' . $prefix . "\n"
        . 'common_suffix_length=' . $suffix . "\n"
        . 'current_byte_at_difference=0x' . $hex($current, $prefix) . "\n"
        . 'seed_byte_at_difference=0x' . $hex($seed, $prefix) . "\n"
        . 'current_window_escaped="' . $escape($currentWindow) . '"' . "\n"
        . 'seed_window_escaped="' . $escape($seedWindow) . '"';
}

/** Escape one raw string immediately before passing it to a MyBB write helper. */
function af_adaptivethemeframework_db_string(string $value): string
{
    global $db;
    return $db->escape_string($value);
}

/** Record a body-free activation breadcrumb before every fallible database operation. */
function af_adaptivethemeframework_activation_stage(string $stage): void
{
    $GLOBALS['af_adaptivethemeframework_activation_stage'] = $stage;
    if (empty($GLOBALS['af_adaptivethemeframework_shutdown_registered'])) {
        $GLOBALS['af_adaptivethemeframework_shutdown_registered'] = true;
        register_shutdown_function(static function (): void {
            $error = error_get_last();
            if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                $fatal = new ErrorException($error['message'], 0, $error['type'], $error['file'], $error['line']);
                if (function_exists('af_store_addon_lifecycle_diagnostic')) {
                    af_store_addon_lifecycle_diagnostic(
                        AF_ADAPTIVETHEMEFRAMEWORK_ID,
                        'enable',
                        (string)($GLOBALS['af_adaptivethemeframework_activation_stage'] ?? 'unknown'),
                        $fatal
                    );
                }
                error_log('[ATF activation] stage=' . ($GLOBALS['af_adaptivethemeframework_activation_stage'] ?? 'unknown')
                    . ' fatal=' . $error['message']);
            }
        });
    }
}

function af_adaptivethemeframework_activation_failure(Throwable $error): bool
{
    $stage = (string)($GLOBALS['af_adaptivethemeframework_activation_stage'] ?? 'unknown');
    error_log('[ATF activation] stage=' . $stage . ' exception=' . get_class($error) . ': ' . $error->getMessage());
    if (function_exists('af_store_addon_lifecycle_diagnostic')) {
        af_store_addon_lifecycle_diagnostic(AF_ADAPTIVETHEMEFRAMEWORK_ID, 'enable', $stage, $error);
    }
    return false;
}

/** @return array<string, string> */
function af_adaptivethemeframework_ownership_columns(): array
{
    return [
        'id' => 'int unsigned NOT NULL AUTO_INCREMENT',
        'template_name' => "varchar(120) NOT NULL DEFAULT ''",
        'template_sid' => 'int NOT NULL DEFAULT 0',
        'template_tid' => 'int unsigned NOT NULL DEFAULT 0',
        'previous_exists' => 'tinyint(1) NOT NULL DEFAULT 0',
        'previous_content' => 'mediumtext NOT NULL',
        'previous_checksum' => "char(64) NOT NULL DEFAULT ''",
        'previous_dateline' => 'int unsigned NOT NULL DEFAULT 0',
        'atf_seed_content' => 'mediumtext NOT NULL',
        'atf_seed_checksum' => "char(64) NOT NULL DEFAULT ''",
        'atf_installed_checksum' => "char(64) NOT NULL DEFAULT ''",
        'atf_version' => "varchar(32) NOT NULL DEFAULT ''",
        // A legacy row gains this value and therefore can never prove ownership.
        'ownership_state' => "varchar(24) NOT NULL DEFAULT 'migration_review'",
        'current_content' => 'mediumtext NOT NULL',
        'created_at' => 'int unsigned NOT NULL DEFAULT 0',
        'updated_at' => 'int unsigned NOT NULL DEFAULT 0',
        'restored_at' => 'int unsigned NOT NULL DEFAULT 0',
    ];
}

require_once __DIR__.'/template-storage.php';

function af_adaptivethemeframework_ensure_ownership_schema(): bool
{
    global $db;
    if (!is_object($db)) {
        return true;
    }
    $table = AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME;
    af_adaptivethemeframework_activation_stage('template_storage_preflight');
    $tables = af_atf_template_storage_tables();
    $exists = $db->table_exists($table);
    // A new owner table is created explicitly below. Validate existing tables before schema changes.
    af_atf_require_template_storage($exists ? $tables : array_values(array_diff($tables, [TABLE_PREFIX.$table])));
    if (!$exists) {
        af_adaptivethemeframework_activation_stage('create_ownership_table');
        $collation = $db->build_create_table_collation();
        if (!$db->write_query("CREATE TABLE " . TABLE_PREFIX . $table . " (
            id int unsigned NOT NULL AUTO_INCREMENT,
            template_name varchar(120) NOT NULL DEFAULT '', template_sid int NOT NULL DEFAULT 0,
            template_tid int unsigned NOT NULL DEFAULT 0, previous_exists tinyint(1) NOT NULL DEFAULT 0,
            previous_content mediumtext NOT NULL, previous_checksum char(64) NOT NULL DEFAULT '',
            previous_dateline int unsigned NOT NULL DEFAULT 0, atf_seed_content mediumtext NOT NULL,
            atf_seed_checksum char(64) NOT NULL DEFAULT '', atf_installed_checksum char(64) NOT NULL DEFAULT '',
            atf_version varchar(32) NOT NULL DEFAULT '', ownership_state varchar(24) NOT NULL DEFAULT 'migration_review',
            current_content mediumtext NOT NULL, created_at int unsigned NOT NULL DEFAULT 0,
            updated_at int unsigned NOT NULL DEFAULT 0, restored_at int unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (id), UNIQUE KEY template_lease (template_sid, template_name),
            KEY ownership_state (ownership_state), KEY template_tid (template_tid)
        ) ENGINE=InnoDB{$collation}", true)) {
            throw new RuntimeException('ATF_TEMPLATE_STORAGE_UNAVAILABLE: '.TABLE_PREFIX.$table
                .'. Could not create the InnoDB table. Verify database privileges.');
        }
    } else {
        foreach (af_adaptivethemeframework_ownership_columns() as $column => $definition) {
            af_adaptivethemeframework_activation_stage('inspect_column[' . $column . ']');
            if (!$db->field_exists($column, $table)) {
                af_adaptivethemeframework_activation_stage('add_column[' . $column . ']');
                $db->add_column($table, $column, $definition);
            }
        }
        $indexes = ['template_lease' => 'UNIQUE KEY template_lease (template_sid, template_name)', 'ownership_state' => 'KEY ownership_state (ownership_state)', 'template_tid' => 'KEY template_tid (template_tid)'];
        foreach ($indexes as $name => $definition) {
            af_adaptivethemeframework_activation_stage('inspect_index[' . $name . ']');
            if (method_exists($db, 'index_exists') && !$db->index_exists($table, $name)) {
                if ($name === 'template_lease') {
                    af_adaptivethemeframework_activation_stage('check_duplicate_leases');
                    $duplicates = $db->write_query(
                        'SELECT template_sid, template_name, COUNT(*) AS cnt FROM '.TABLE_PREFIX.$table
                        .' GROUP BY template_sid, template_name HAVING COUNT(*) > 1 LIMIT 1'
                    );
                    $duplicate = $db->fetch_array($duplicates);
                    if ($duplicate) {
                        throw new RuntimeException(
                            'duplicate ownership leases require manual reconciliation for template set '
                            .(int)$duplicate['template_sid'].' and template '.(string)$duplicate['template_name']
                        );
                    }
                }
                af_adaptivethemeframework_activation_stage('add_index[' . $name . ']');
                $db->write_query('ALTER TABLE ' . TABLE_PREFIX . $table . ' ADD ' . $definition);
            }
        }
    }
    af_adaptivethemeframework_activation_stage('validate_schema');
    af_atf_require_template_storage($tables);
    if (!$db->table_exists($table)) {
        throw new RuntimeException('ownership table does not exist after schema migration');
    }
    foreach (array_keys(af_adaptivethemeframework_ownership_columns()) as $column) {
        if (!$db->field_exists($column, $table)) {
            throw new RuntimeException('ownership column is missing after schema migration: ' . $column);
        }
    }
    if (method_exists($db, 'index_exists')) {
        foreach (['template_lease', 'ownership_state', 'template_tid'] as $index) {
            if (!$db->index_exists($table, $index)) {
                throw new RuntimeException('ownership index is missing after schema migration: ' . $index);
            }
        }
    }
    return true;
}

/** Schema-only diagnostic path: it never reads from or writes to templates. */
function af_adaptivethemeframework_schema_readiness(): bool
{
    try {
        return af_adaptivethemeframework_ensure_ownership_schema()
            && af_adaptivethemeframework_ensure_preferences_schema()
            && af_atf_forum_image_schema();
    } catch (Throwable $error) {
        return af_adaptivethemeframework_activation_failure($error);
    }
}

/**
 * Validate every declared template seed before activation mutates any template
 * ownership state. This keeps activation atomic when a deployment is missing a
 * newly declared seed file.
 *
 * @throws RuntimeException
 */
function af_adaptivethemeframework_validate_template_seeds(): void
{
    foreach (af_adaptivethemeframework_template_seeds() as $templateName => $seedPath) {
        af_adaptivethemeframework_activation_stage('validate_template_seed[template=' . $templateName . ']');

        if (!is_file($seedPath) || !is_readable($seedPath)) {
            throw new RuntimeException(
                'template seed is missing or unreadable: template=' . $templateName
                . '; path=' . $seedPath
            );
        }

        $seed = file_get_contents($seedPath);
        if (!is_string($seed) || $seed === '') {
            throw new RuntimeException(
                'template seed is empty or unreadable: template=' . $templateName
                . '; path=' . $seedPath
            );
        }
    }
}

/** Acquire reversible, per-template-set leases. Master sid=-2 is read only. */
function af_adaptivethemeframework_acquire_templates(): bool
{
    af_adaptivethemeframework_discover_compatibility_providers();

    try {
        // Preflight the complete seed set first. If a deployment forgot one
        // file, fail before the first template lease/write instead of leaving a
        // partially acquired ATF ownership state.
        af_adaptivethemeframework_validate_template_seeds();
        af_adaptivethemeframework_ensure_ownership_schema();
    } catch (Throwable $error) {
        return af_adaptivethemeframework_activation_failure($error);
    }

    foreach (af_adaptivethemeframework_template_seeds() as $name => $path) {
        if (!af_adaptivethemeframework_acquire_template($name, $path, true)) {
            return false;
        }
    }
    af_adaptivethemeframework_refresh_template_cache();
    return true;
}

/** Build a body-free ownership error containing all checksum evidence. */
function af_adaptivethemeframework_ownership_conflict(
    string $templateName,
    int $sid,
    string $state,
    string $currentChecksum,
    string $previousChecksum,
    string $installedChecksum,
    string $seedChecksum,
    string $diagnostic = ''
): RuntimeException {
    return new RuntimeException(
        "ATF ownership conflict:\n"
        . 'template=' . $templateName . "\n"
        . 'sid=' . $sid . "\n"
        . 'state=' . $state . "\n"
        . 'current=' . $currentChecksum . "\n"
        . 'previous=' . $previousChecksum . "\n"
        . 'installed=' . $installedChecksum . "\n"
        . 'seed=' . $seedChecksum
        . ($diagnostic === '' ? '' : "\n" . $diagnostic)
    );
}

/** Use the same MyBB writer for both halves of a legacy lease. No DDL runs inside this boundary. */
function af_atf_legacy_lease_transaction(callable $work): mixed
{
    global $db;
    $tables = af_atf_template_storage_tables();

    $autocommit = $db->write_query('SELECT @@autocommit AS enabled', true);
    // MySQL rejects SET TRANSACTION while a transaction is already active.
    if (!$autocommit || (int)$db->fetch_field($autocommit, 'enabled') !== 1
        || !$db->write_query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ', true)
        || !$db->write_query('START TRANSACTION', true)) {
        throw new RuntimeException('ATF_TEMPLATE_TRANSACTION_UNAVAILABLE');
    }

    try {
        foreach ($tables as $table) {
            if (!$db->write_query("SELECT 1 FROM `{$table}` LIMIT 0 FOR UPDATE", true)) {
                throw new RuntimeException('ATF_TEMPLATE_STORAGE_UNAVAILABLE: '.$table
                    .'. Open AdvancedFunctionality > ATF template storage.');
            }
        }
        af_atf_require_template_storage($tables);
        $result = $work();
        if (!$db->write_query('COMMIT', true)) {
            throw new RuntimeException('ATF_TEMPLATE_COMMIT_UNCONFIRMED');
        }
        return $result;
    } catch (Throwable $error) {
        if (!$db->write_query('ROLLBACK', true)) {
            throw new RuntimeException('ATF_TEMPLATE_ROLLBACK_UNCONFIRMED', 0, $error);
        }
        throw $error;
    }
}

function af_atf_legacy_lease_row(string $table, string $where): array
{
    global $db;
    $result = $db->write_query('SELECT * FROM ' . TABLE_PREFIX . $table . ' WHERE ' . $where . ' LIMIT 2 FOR UPDATE', true);
    if (!$result || $db->num_rows($result) > 1) {
        throw new RuntimeException('ATF_TEMPLATE_IDENTITY_UNVERIFIED');
    }
    return $db->fetch_array($result) ?: [];
}

function af_adaptivethemeframework_acquire_template(string $templateName, string $seedPath, bool $schemaReady = false): bool
{
    global $db;
    if (!is_object($db)) {
        return af_adaptivethemeframework_activation_failure(new RuntimeException('ATF_TEMPLATE_TRANSACTION_UNAVAILABLE'));
    }
    try {
        $templateNameSql = $db->escape_string($templateName);
        if (!$schemaReady) af_adaptivethemeframework_ensure_ownership_schema();
        af_adaptivethemeframework_activation_stage('validate_template_seed[template=' . $templateName . ']');
        $seed = @file_get_contents($seedPath);
        $seed = is_string($seed) ? $seed : '';
        if ($seed === '') {
            throw new RuntimeException('template seed is empty or unreadable');
        }
        $seedChecksum = af_adaptivethemeframework_checksum($seed);
        $now = defined('TIME_NOW') ? TIME_NOW : time();
        $sets = $db->write_query('SELECT sid FROM ' . TABLE_PREFIX . 'templatesets WHERE sid>0 ORDER BY sid', true);
        if (!$sets) {
            throw new RuntimeException('ATF_TEMPLATE_SETS_UNAVAILABLE');
        }
        while ($set = $db->fetch_array($sets)) {
            $sid = (int)$set['sid'];
            af_adaptivethemeframework_activation_stage('inspect_template[template=' . $templateName . ',sid=' . $sid . ']');
            $failure = af_atf_legacy_lease_transaction(static function () use ($db, $templateName, $templateNameSql, $seed, $seedChecksum, $now, $sid): ?RuntimeException {
                $table = AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME;
                $identity = "template_sid='{$sid}' AND template_name='{$templateNameSql}'";
                $templateIdentity = "title='{$templateNameSql}' AND sid='{$sid}'";
                $lease = af_atf_legacy_lease_row($table, $identity);
                if (!af_atf_legacy_lease_row('templatesets', "sid='{$sid}'")) {
                    throw new RuntimeException('ATF_TEMPLATE_SET_UNAVAILABLE');
                }
                $live = af_atf_legacy_lease_row('templates', $templateIdentity);
                $exists = !empty($live);
                $master = af_atf_legacy_lease_row('templates', "title='{$templateNameSql}' AND sid='-2'");
                if (!$master) {
                    throw new RuntimeException('master template (sid=-2) was not found');
                }
                $current = (string)($exists ? $live['template'] : $master['template']);
                if ($lease) {
                    $currentChecksum = af_adaptivethemeframework_checksum($current);
                    $previousChecksum = (string)$lease['previous_checksum'];
                    $installedChecksum = (string)$lease['atf_installed_checksum'];

                    // A completed release ends ATF ownership for this template. If
                    // the template changes while ATF is inactive, those bytes are
                    // the new pre-ATF baseline on the next acquisition; comparing
                    // them forever with the first-ever previous_content produces a
                    // false manual_override conflict. A failed reacquisition changes
                    // the diagnostic state to manual_override, but deliberately
                    // leaves restored_at intact, so the next attempt can still prove
                    // that no active ATF lease owned the intervening edits.
                    $releasedLease = (int)($lease['restored_at'] ?? 0) > 0
                        && in_array((string)($lease['ownership_state'] ?? ''), ['restored', 'manual_override'], true);
                    if ($releasedLease) {
                        $previousChecksum = $currentChecksum;
                        $lease['previous_content'] = $current;
                        $lease['previous_checksum'] = $currentChecksum;
                        $lease['previous_exists'] = $exists ? 1 : 0;
                        $lease['previous_dateline'] = (int)($exists
                            ? ($live['dateline'] ?? 0)
                            : ($master['dateline'] ?? 0));

                        af_adaptivethemeframework_activation_stage(
                            'rebase_released_lease[template=' . $templateName . ',sid=' . $sid . ']'
                        );
                        $db->update_query(
                            AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME,
                            [
                                'template_tid' => $exists ? (int)$live['tid'] : 0,
                                'previous_exists' => $exists ? 1 : 0,
                                'previous_content' => af_adaptivethemeframework_db_string($current),
                                'previous_checksum' => af_adaptivethemeframework_db_string($currentChecksum),
                                'previous_dateline' => (int)$lease['previous_dateline'],
                                'current_content' => af_adaptivethemeframework_db_string(''),
                                'updated_at' => $now,
                            ],
                            "id='" . (int)$lease['id'] . "'"
                        );
                    }

                    $previousValid = $previousChecksum !== ''
                        && hash_equals($previousChecksum, af_adaptivethemeframework_checksum((string)$lease['previous_content']));
                    $matchesPrevious = $previousValid && hash_equals($previousChecksum, $currentChecksum);
                    $matchesInstalled = $installedChecksum !== '' && hash_equals($installedChecksum, $currentChecksum);
                    $matchesSeed = hash_equals($seedChecksum, $currentChecksum);
                    $matchesCanonicalSeed = $previousValid && !$matchesSeed && hash_equals(
                        af_adaptivethemeframework_canonical_template_checksum($seed),
                        af_adaptivethemeframework_canonical_template_checksum($current)
                    );
                    $compatibility = (!$matchesPrevious && !$matchesInstalled && !$matchesSeed)
                        ? af_adaptivethemeframework_normalize_compatible_template($templateName, $current)
                        : null;
                    $matchesCompatibleSeed = $compatibility !== null
                        && hash_equals($seedChecksum, af_adaptivethemeframework_checksum($compatibility['normalized_content']));
                    $matchesCanonicalCompatibleSeed = $compatibility !== null
                        && $previousValid
                        && hash_equals(
                            af_adaptivethemeframework_canonical_template_checksum($seed),
                            af_adaptivethemeframework_canonical_template_checksum(
                                (string)$compatibility['normalized_content']
                            )
                        );
                    $matchesCompatibleBoundaryNewlineSeed = $compatibility !== null
                        && $previousValid
                        && af_adaptivethemeframework_matches_compatible_boundary_newline(
                            $seed,
                            (string)$compatibility['normalized_content']
                        );
                    $matchesLegacyComposeCleanupSeed = $previousValid
                        && af_adaptivethemeframework_matches_legacy_compose_cleanup(
                            $templateName,
                            $seed,
                            $current
                        );
                    // Both slots may contain known card revisions after a partial update.
                    // Recovery must still have a verified pre-ATF backup.
                    $matchesKnownForumCard = false;
                    if ($previousValid && !$matchesInstalled && !$matchesSeed
                        && in_array($templateName, ['forumbit_depth2_forum', 'forumbit_depth2_forum_lastpost'], true)
                        && af_adaptivethemeframework_is_forum_card_template($current)) {
                        $cardSeed = $templateName === 'forumbit_depth2_forum' ? $seed
                            : (string)file_get_contents(__DIR__.'/templates/forumbit_depth2_forum.html');
                        $legacyCardSeed = str_replace(
                            '<!--atf-subforums:{$forum[\'fid\']}-->{$subforums}<!--/atf-subforums-->',
                            '{$subforums}', $cardSeed
                        );
                        $checksum = af_adaptivethemeframework_canonical_template_checksum($current);
                        $matchesKnownForumCard = hash_equals($checksum, af_adaptivethemeframework_canonical_template_checksum($cardSeed))
                            || hash_equals($checksum, af_adaptivethemeframework_canonical_template_checksum($legacyCardSeed));
                    }
                    $diagnostic = '';
                    if (!$matchesPrevious && !$matchesInstalled && !$matchesSeed) {
                        $diagnostic = af_adaptivethemeframework_normalizer_diagnostic($seed, $current, $compatibility)
                            . "\nsid=" . $sid;
                        // Emit the same body-free evidence for both successful
                        // compatibility recovery and fail-closed conflicts.
                        error_log("[ATF compatibility]\n" . $diagnostic);
                    }

                    // Reconcile every activation from checksum evidence. States such as
                    // manual_override are diagnostic, not permanent locks.
                    $changedIdentity = !$releasedLease && (int)$lease['template_tid'] > 0
                        && (!$exists || (int)$lease['template_tid'] !== (int)$live['tid']);
                    if (!$previousValid || $changedIdentity || (!$matchesPrevious && !$matchesInstalled && !$matchesSeed
                        && !$matchesCanonicalSeed && !$matchesCompatibleSeed && !$matchesCanonicalCompatibleSeed
                        && !$matchesCompatibleBoundaryNewlineSeed && !$matchesLegacyComposeCleanupSeed && !$matchesKnownForumCard)) {
                        af_adaptivethemeframework_activation_stage('update_lease[template=' . $templateName . ',sid=' . $sid . ']');
                        $db->update_query(AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME, ['ownership_state' => af_adaptivethemeframework_db_string('manual_override'), 'current_content' => af_adaptivethemeframework_db_string($current), 'updated_at' => $now], "id='".(int)$lease['id']."'");
                        return af_adaptivethemeframework_ownership_conflict($templateName, $sid, (string)$lease['ownership_state'], $currentChecksum, $previousChecksum, $installedChecksum, $seedChecksum, $diagnostic);
                    }

                } else {
                    $record = ['template_name' => af_adaptivethemeframework_db_string($templateName), 'template_sid' => $sid, 'template_tid' => $exists ? (int)$live['tid'] : 0, 'previous_exists' => $exists ? 1 : 0, 'previous_content' => af_adaptivethemeframework_db_string($current), 'previous_checksum' => af_adaptivethemeframework_db_string(af_adaptivethemeframework_checksum($current)), 'previous_dateline' => (int)($exists ? ($live['dateline'] ?? 0) : ($master['dateline'] ?? 0)), 'atf_seed_content' => af_adaptivethemeframework_db_string($seed), 'atf_seed_checksum' => af_adaptivethemeframework_db_string($seedChecksum), 'atf_installed_checksum' => af_adaptivethemeframework_db_string($seedChecksum), 'atf_version' => af_adaptivethemeframework_db_string(AF_ADAPTIVETHEMEFRAMEWORK_VERSION), 'ownership_state' => af_adaptivethemeframework_db_string('owned'), 'current_content' => af_adaptivethemeframework_db_string(''), 'created_at' => $now, 'updated_at' => $now, 'restored_at' => 0];
                    af_adaptivethemeframework_activation_stage('create_lease[template=' . $templateName . ',sid=' . $sid . ']');
                    $db->insert_query(AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME, $record);
                }

                af_adaptivethemeframework_activation_stage(($exists ? 'write_template' : 'insert_template_override') . '[template=' . $templateName . ',sid=' . $sid . ']');
                $unchanged = $exists && $lease && $matchesSeed;
                if ($exists) {
                    if (!$unchanged) {
                        $db->update_query('templates', ['template' => af_adaptivethemeframework_db_string($seed), 'dateline' => $now], "tid='".(int)$live['tid']."'");
                    }
                    $tid = (int)$live['tid'];
                } else {
                    // MyBB 1.8.40 columns: title, template, sid, version, status, dateline.
                    $tid = (int)$db->insert_query('templates', ['title' => af_adaptivethemeframework_db_string($templateName), 'template' => af_adaptivethemeframework_db_string($seed), 'sid' => $sid, 'version' => af_adaptivethemeframework_db_string('1840'), 'status' => af_adaptivethemeframework_db_string(''), 'dateline' => $now]);
                }
                af_adaptivethemeframework_activation_stage('verify_template[template=' . $templateName . ',sid=' . $sid . ']');
                $installed = af_atf_legacy_lease_row('templates', $templateIdentity);
                if (!$installed || (int)$installed['tid'] !== $tid
                    || (!$unchanged && (int)$installed['dateline'] !== $now)
                    || !hash_equals($seedChecksum, af_adaptivethemeframework_checksum((string)$installed['template']))) {
                    throw new RuntimeException('ATF_TEMPLATE_WRITE_UNVERIFIED');
                }
                $db->update_query($table, [
                    'template_tid' => $tid,
                    'atf_seed_content' => af_adaptivethemeframework_db_string($seed),
                    'atf_seed_checksum' => af_adaptivethemeframework_db_string($seedChecksum),
                    'atf_installed_checksum' => af_adaptivethemeframework_db_string($seedChecksum),
                    'atf_version' => af_adaptivethemeframework_db_string(AF_ADAPTIVETHEMEFRAMEWORK_VERSION),
                    'ownership_state' => 'owned',
                    'current_content' => '',
                    'updated_at' => $now,
                    'restored_at' => 0,
                ], $identity);
                $saved = af_atf_legacy_lease_row($table, $identity);
                if (!$saved || (int)$saved['template_tid'] !== $tid || $saved['ownership_state'] !== 'owned'
                    || !hash_equals($seedChecksum, (string)$saved['atf_installed_checksum'])
                    || !hash_equals($seedChecksum, (string)$saved['atf_seed_checksum'])
                    || (string)$saved['atf_seed_content'] !== $seed || (int)$saved['restored_at'] !== 0
                    || !hash_equals((string)$saved['previous_checksum'],
                        af_adaptivethemeframework_checksum((string)$saved['previous_content']))) {
                    throw new RuntimeException('ATF_TEMPLATE_LEASE_UNVERIFIED');
                }
                return null;
            });
            if ($failure !== null) {
                throw $failure;
            }
            af_adaptivethemeframework_refresh_template_cache();
        }
        return true;
    } catch (Throwable $error) {
        return af_adaptivethemeframework_activation_failure($error);
    }
}

function af_adaptivethemeframework_release_templates(): bool
{
    global $db;
    $table = AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME;
    if (!is_object($db)) {
        return false;
    }
    if (!$db->table_exists($table) && !af_is_addon_enabled(AF_ADAPTIVETHEMEFRAMEWORK_ID)) {
        return true;
    }

    $states = "ownership_state IN ('owned','restore_conflict','restore_failed','write_failed') OR
        (ownership_state='manual_override' AND restored_at=0)";
    $ok = true;
    try {
        af_adaptivethemeframework_activation_stage('template_storage_preflight');
        af_atf_require_template_storage(af_atf_template_storage_tables());
        $candidates = $db->write_query('SELECT id,template_sid,template_name FROM ' . TABLE_PREFIX . $table
            . ' WHERE ' . $states . ' ORDER BY id', true);
        if (!$candidates) {
            throw new RuntimeException('ATF_TEMPLATE_LEASE_READ_FAILED');
        }
        while ($candidate = $db->fetch_array($candidates)) {
            $id = (int)$candidate['id'];
            $sid = (int)$candidate['template_sid'];
            $name = (string)$candidate['template_name'];
            af_adaptivethemeframework_activation_stage('restore[template=' . $name . ',sid=' . $sid . ']');
            $restored = af_atf_legacy_lease_transaction(static function () use ($db, $table, $sid, $name, $id, $states): bool {
                $lease = af_atf_legacy_lease_row($table, "id={$id} AND ({$states})");
                if (!$lease || (int)$lease['template_sid'] !== $sid || $lease['template_name'] !== $name) {
                    throw new RuntimeException('ATF_TEMPLATE_LEASE_CHANGED');
                }

                $identity = "title='" . $db->escape_string($name) . "' AND sid={$sid}";
                $live = af_atf_legacy_lease_row('templates', $identity);
                $current = (string)($live['template'] ?? '');
                $previous = (string)$lease['previous_content'];
                $seed = (string)$lease['atf_seed_content'];
                $now = defined('TIME_NOW') ? TIME_NOW : time();
                $matchesInstalled = $live && hash_equals((string)$lease['atf_installed_checksum'],
                    af_adaptivethemeframework_checksum($current));
                $matchesSeed = $live && hash_equals((string)$lease['atf_seed_checksum'], af_adaptivethemeframework_checksum($seed))
                    && hash_equals(af_adaptivethemeframework_canonical_template_checksum($seed),
                        af_adaptivethemeframework_canonical_template_checksum($current));
                $validBackup = hash_equals((string)$lease['previous_checksum'], af_adaptivethemeframework_checksum($previous));
                if ((!$matchesInstalled && !$matchesSeed) || !$validBackup
                    || (int)$lease['template_tid'] !== (int)($live['tid'] ?? 0)) {
                    $db->update_query($table, ['ownership_state' => 'restore_conflict',
                        'current_content' => af_adaptivethemeframework_db_string($current), 'updated_at' => $now], "id={$id}");
                    if ((af_atf_legacy_lease_row($table, "id={$id}")['ownership_state'] ?? '') !== 'restore_conflict') {
                        throw new RuntimeException('ATF_TEMPLATE_CONFLICT_UNVERIFIED');
                    }
                    return false;
                }

                $tid = (int)$live['tid'];
                $dateline = (int)$lease['previous_dateline'];
                $hadOverride = (int)$lease['previous_exists'] === 1;
                if ($hadOverride) {
                    $db->update_query('templates', ['template' => af_adaptivethemeframework_db_string($previous),
                        'dateline' => $dateline], "tid={$tid}");
                } else {
                    $db->delete_query('templates', "tid={$tid}");
                }
                $restored = af_atf_legacy_lease_row('templates', $identity);
                if ($hadOverride ? (!$restored || (int)$restored['tid'] !== $tid
                    || (int)$restored['dateline'] !== $dateline || (string)$restored['template'] !== $previous) : (bool)$restored) {
                    throw new RuntimeException('ATF_TEMPLATE_RESTORE_UNVERIFIED');
                }
                $db->update_query($table, ['ownership_state' => 'restored', 'updated_at' => $now, 'restored_at' => $now], "id={$id}");
                $saved = af_atf_legacy_lease_row($table, "id={$id}");
                if (!$saved || $saved['ownership_state'] !== 'restored' || (int)$saved['restored_at'] !== $now) {
                    throw new RuntimeException('ATF_TEMPLATE_RELEASE_UNVERIFIED');
                }
                return true;
            });
            if ($restored) {
                af_adaptivethemeframework_refresh_template_cache();
            } else {
                $ok = false;
                af_store_addon_lifecycle_diagnostic(AF_ADAPTIVETHEMEFRAMEWORK_ID, 'disable',
                    'restore', new RuntimeException("ATF_TEMPLATE_RESTORE_CONFLICT: {$name}/{$sid}"));
            }
        }
    } catch (Throwable $error) {
        af_store_addon_lifecycle_diagnostic(AF_ADAPTIVETHEMEFRAMEWORK_ID, 'disable',
            (string)($GLOBALS['af_adaptivethemeframework_activation_stage'] ?? 'restore'), $error);
        return false;
    }
    return $ok;
}

function af_adaptivethemeframework_refresh_template_cache(): void
{
    // MyBB 1.8.40 has no cache_templatesets() API. Templates are loaded from
    // the templates table into the per-request template object, so activation
    // and deactivation require no persistent cache rebuild.
}
