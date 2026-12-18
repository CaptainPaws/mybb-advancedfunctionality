<?php
if (!defined('IN_MYBB')) die('No direct access');

const AF_FASTNEWS_DIAGNOSTIC_LIMIT = 100;
const AF_FASTNEWS_DIAGNOSTIC_GUARD = "<?php exit; ?>\n";

final class AF_Fastnews_Header_Block_Error extends RuntimeException
{
    public function __construct(public readonly string $blockId, Throwable $cause)
    {
        parent::__construct('Failed to render FastNews block '.$blockId, 0, $cause);
    }
}

function af_fastnews_diagnostic_category(string $stage): string
{
    if (str_starts_with($stage, 'preview_')) return 'preview';
    return match ($stage) {
        'apply_operation', 'validate_draft', 'save_draft', 'read_draft' => 'save',
        'change_publication', 'read_previous_publication' => 'publication',
        'migration' => 'migration',
        default => 'frontend',
    };
}

/** One bounded, guarded AF cache file. Serialize updates and clearing with the same lock. */
function af_fastnews_diagnostic_journal(?array $entry = null, bool $clear = false): ?array
{
    $path = AF_CACHE.'fastnews_header_diagnostics.php';
    $write = $entry !== null || $clear;
    if (is_link($path)) return null;
    if ($entry === null && !is_file($path)) return is_dir(AF_CACHE) ? [] : null;
    $file = @fopen($path, $write ? 'c+b' : 'rb');
    if ($file === false) return null;

    try {
        if (!@flock($file, $write ? LOCK_EX : LOCK_SH)) return null;
        $raw = @stream_get_contents($file, 262145);
        if (!is_string($raw) || ($raw !== '' && !str_starts_with($raw, AF_FASTNEWS_DIAGNOSTIC_GUARD))) return null;
        $entries = $raw === '' ? [] : json_decode(substr($raw, strlen(AF_FASTNEWS_DIAGNOSTIC_GUARD)), true);
        if (!is_array($entries) && !$clear) return null;
        if (!$write) return $entries;

        if ($clear) $entries = [];
        else array_unshift($entries, $entry);
        $entries = array_slice($entries, 0, AF_FASTNEWS_DIAGNOSTIC_LIMIT);
        $payload = AF_FASTNEWS_DIAGNOSTIC_GUARD.json_encode($entries,
            JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_UNESCAPED_UNICODE);
        if ($raw === '') @chmod($path, 0600);
        if (!@rewind($file) || @fwrite($file, $payload) !== strlen($payload)
            || !@ftruncate($file, strlen($payload)) || !@fflush($file)) return null;
        return $entries;
    } catch (Throwable) {
        return null;
    } finally {
        fclose($file);
    }
}

/** Extract only a known project dependency and a fixed cause; discard PHP's include_path and raw text. */
function af_fastnews_diagnostic_dependency(string $message): ?array
{
    $path = 'inc/plugins/advancedfunctionality/addons/(?:'
        .'adaptivethemeframework/(?:adaptivethemeframework|admin|admin-background-effects|header-settings|header-zones|header-grid|header-logo|visual-families)'
        .'|fastnews/header-panel-render)\.php';
    if (preg_match('~\AHeader dependency (missing or inaccessible|not readable|could not be opened): ('.$path.')\z~D', $message, $match)) {
        return [$match[1], $match[2]];
    }

    $message = str_replace('\\', '/', $message);
    $prefix = "(?:[^'\x22()\r\n]*/)?";
    if (preg_match('~\A(?:require(?:_once)?\(\): )?Failed opening required [\'"]'.$prefix.'('.$path.')[\'"](?: \(include_path=.*\))?\z~D', $message, $match)) {
        return ['could not be opened', $match[1]];
    }
    if (preg_match('~\Arequire(?:_once)?\('.$prefix.'('.$path.')\): Failed to open stream: (No such file or directory|Permission denied)\z~D', $message, $match)) {
        return [$match[2] === 'Permission denied' ? 'not readable' : 'missing or inaccessible', $match[1]];
    }
    return null;
}

/** Raw exception messages can contain SQL, request bodies, URLs or credentials. Keep only known-safe forms. */
function af_fastnews_diagnostic_message(Throwable $error): string
{
    $message = $error->getMessage();
    $dependency = af_fastnews_diagnostic_dependency($message);
    if ($dependency !== null) return 'Header dependency '.$dependency[0].': '.$dependency[1];
    $safe = [
        'ATF preview dependencies are unavailable.',
        'FastNews publication provider is unavailable.',
        'FastNews panel renderer file is missing.',
        'FastNews did not return modules for a published panel.',
        'FastNews publication marker is unavailable.',
        'Publication store unavailable before legacy cutover.',
        'The index has no supported full header slot.',
    ];
    if (function_exists('af_fastnews_lang')) {
        foreach (['hdr_draft_unavailable', 'hdr_migration_pending', 'hdr_draft_unconfirmed',
            'hdr_draft_lock_failed', 'hdr_draft_invalid', 'hdr_draft_conflict', 'hdr_previous_unavailable',
            'hdr_restore_unconfirmed', 'hdr_posts_unavailable', 'hdr_threads_unavailable', 'hdr_users_unavailable',
            'hdr_effects_invalid', 'hdr_version_unknown', 'hdr_invalid_blocks'] as $key) {
            $safe[] = af_fastnews_lang($key);
        }
    }
    if (in_array($message, $safe, true)) return $message;
    if (preg_match('~\A(?:Publication source: (?:previous|default)|FastNews publication (?:revision mismatch: (?:current|previous|default) / |write failed: )(?:conflict|invalid_current|invalid_current_and_previous|invalid_data|invalid_revision|unconfirmed|database_error|database_unavailable|not_found|deleted|unchanged))\z~D', $message)) {
        return $message;
    }
    if ($error instanceof Error && preg_match('~\ACall to undefined function ((?:af_[a-z0-9_]{1,100}|[a-z][a-z0-9_]{0,49}))\(\)\z~iD', $message)) {
        return $message;
    }
    if ($error instanceof Error && preg_match('~\A(?:Undefined constant "[A-Z_][A-Z0-9_]{0,59}"|Call to a member function [a-z_][a-z0-9_]{0,59}\(\) on (?:null|false))\z~D', $message)) {
        return $message;
    }
    if ($error instanceof TypeError && preg_match('~\A((?:af_[a-z0-9_]{1,100}|[a-z][a-z0-9_]{0,49})\(\): (?:Argument #[0-9]+ \(\$[a-z0-9_]+\)|Return value) must be of type [a-z0-9_|?]+, [a-z0-9_]+ (?:given|returned))~i', $message, $match)) {
        return $match[1];
    }
    if (preg_match('~\AMissing ATF preview stylesheet: adaptivethemeframework/assets/[a-z0-9_/-]+\.css\z~D', $message)) {
        return $message;
    }
    return '';
}

function af_fastnews_diagnostic_context(array $context): array
{
    $safe = [];
    $enums = [
        'zone'=>['hero','panel','below'],
        'page_context'=>array_merge(['excluded'], function_exists('af_fastnews_header_page_defaults') ? array_keys(af_fastnews_header_page_defaults()) : []),
        'visibility'=>['enabled','disabled','excluded'],
        'slot'=>['semantic','shell','native_content','legacy_main','index','missing','unchecked'],
        'render'=>['inserted','empty','failed','skipped'],
        'publication'=>['revision','legacy_or_default','unchecked'],
        'placement_reason'=>['route_or_response_excluded','visibility_disabled','slot_missing','empty_composition','renderer_failed','placed'],
        'fallback'=>['default','omitted','legacy_setting','split_markers','installed_template','previous'],
        'family'=>array_merge(['scope'], function_exists('af_atf_visual_family_registry')
            ? array_keys(af_atf_visual_family_registry()) : []),
        'device'=>['base','desktop','tablet','mobile'],
        'viewport'=>['scope','desktop','tablet','mobile','full'],
        'operation'=>['save_logo','apply_preset','save_layout','add','copy','move','up','down','toggle','delete','preview','save','publish','restore'],
        'collection'=>['blocks','news'],
        'status'=>['conflict','invalid_data','invalid_revision','invalid_current','unconfirmed','database_error','unchanged'],
        'source'=>['current','previous','default'],
        'reason'=>['database_unavailable','not_found','deleted','invalid_current','invalid_current_and_previous'],
        'afn_source'=>['draft','published'],
        'afn_audience'=>['member','guest'],
        'afn_scheme'=>['dark','light'],
    ];
    $enums['edit_family'] = $enums['afn_preview_family'] = $enums['family'];
    $enums['edit_device'] = $enums['device'];
    $enums['afn_viewport'] = $enums['viewport'];
    foreach ($enums as $key => $values) {
        if (in_array($context[$key] ?? null, $values, true)) $safe[$key] = $context[$key];
    }
    foreach (['block_id'=>'/\Ab[0-9a-f]{12}\z/D', 'revision'=>'/\A[0-9a-f]{32}\z/D'] as $key => $pattern) {
        if (is_string($context[$key] ?? null) && preg_match($pattern, $context[$key])) $safe[$key] = $context[$key];
    }
    return $safe;
}

/** Use a single correlation ID in ACP and the existing AF PHP error log. */
function af_fastnews_header_diagnostic(string $stage, Throwable $error, array $context = []): string
{
    $id = bin2hex(random_bytes(8));
    if ($error instanceof AF_Fastnews_Header_Block_Error && $error->getPrevious() !== null) {
        $context['block_id'] = $error->blockId;
        $error = $error->getPrevious();
    }
    $root = rtrim(str_replace('\\', '/', MYBB_ROOT), '/').'/';
    $file = str_replace('\\', '/', $error->getFile());
    $file = str_starts_with($file, $root) ? substr($file, strlen($root)) : '';
    $entry = [
        'error_id'=>$id, 'recorded_at'=>time(), 'stage'=>$stage,
        'exception'=>preg_replace('/[^a-z0-9_\\\\]/i', '', explode('@', get_class($error), 2)[0]),
        'message'=>af_fastnews_diagnostic_message($error),
        'file'=>$file, 'line'=>$error->getLine(), 'context'=>af_fastnews_diagnostic_context($context),
    ];
    error_log('[AF FastNews header] '.json_encode($entry, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    if (af_fastnews_diagnostic_journal($entry) === null) {
        error_log('[AF FastNews header] journal unavailable; error_id='.$id);
    }
    return $id;
}

/** An ACP-issued ticket authorizes only an entry in the existing diagnostic journal. */
function af_fastnews_header_trace_ticket(int $window): string
{
    global $mybb;
    $uid = (int)($mybb->user['uid'] ?? 0);
    $secret = (string)($mybb->settings['internal']['encryption_key'] ?? '');
    if ($uid <= 0 || $secret === '') return '';
    return hash_hmac('sha256', 'afn-header-placement:'.$uid.':'.$window, $secret);
}

function af_fastnews_trace_public_header(array $context): void
{
    global $mybb;
    static $recorded = false;
    if ($recorded || defined('IN_ADMINCP') || !$mybb->get_input('afn_header_trace')) return;
    $ticket = $mybb->get_input('afn_header_trace');
    $expected = af_fastnews_header_trace_ticket(intdiv(TIME_NOW, 900));
    if ($expected === '' || !hash_equals($expected, $ticket)
        || !function_exists('af_atf_can_preview_families') || !af_atf_can_preview_families()) return;
    $recorded = true;
    af_fastnews_diagnostic_journal([
        'error_id'=>bin2hex(random_bytes(8)), 'recorded_at'=>TIME_NOW, 'stage'=>'public_header_placement',
        'exception'=>'', 'message'=>'', 'file'=>'', 'line'=>0, 'context'=>af_fastnews_diagnostic_context($context),
    ]);
}

function af_fastnews_diagnostic_url(string $id = ''): string
{
    return 'index.php?'.http_build_query(['module'=>AF_PLUGIN_ID, 'af_view'=>'fastnews', 'action'=>'diagnostics']
        + ($id === '' ? [] : ['diagnostic_id'=>$id]));
}
