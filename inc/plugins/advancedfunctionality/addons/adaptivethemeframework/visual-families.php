<?php
if (!defined('IN_MYBB')) die('No direct access');

function af_atf_header_lang(string $key, int|string ...$args): string
{
    global $lang;
    $name = 'atf_header_'.$key;
    $text = (string)($lang->$name ?? $name);
    return $args ? $lang->sprintf($text, ...$args) : $text;
}

function af_atf_visual_family_label(string $id): string
{
    return af_atf_header_lang('family_'.$id);
}

/** ATF visual identities are independent of the forum's accent and background registries. */
function af_atf_visual_family_registry(): array
{
    $frames = [
        'page'=>'pun', 'category'=>'category', 'forum'=>'card', 'card'=>'card', 'statistics'=>'statistics',
        'metric'=>'metric', 'navigation'=>'navigation', 'drawer'=>'compact', 'modal'=>'modal',
        'separator'=>'separator', 'forum-status'=>'icon',
    ];
    $header = [
        'frames'=>['outer'=>'ornate', 'block'=>'card'],
        'separator'=>'separator',
        'links'=>['style'=>'text', 'effect'=>'surface'],
        'buttons'=>['style'=>'button', 'effect'=>'surface'],
        'composition'=>[
            'base'=>['anchor'=>'flow'],
            'types'=>['banner'=>['zone'=>'hero'], 'links'=>['style'=>'transparent']],
        ],
        'decorative_areas'=>[
            'rear'=>['above'=>'page-background', 'below'=>'rear-logo'],
            'front'=>['above'=>'header-content', 'below'=>'frame-ornaments'],
        ],
    ];
    return [
        'gothic'=>[
            'label'=>af_atf_visual_family_label('gothic'), 'ready'=>true,
            // The public WARP baseline remains until ACP approves this design.
            'design'=>[
                'sprite'=>['file'=>'gothic.svg', 'prefix'=>'atf-gothic-'],
                'frames'=>$frames,
                'tokens'=>[
                    'frame-accent'=>'var(--atf-theme-accent, #a76af2)',
                    'frame-radius'=>'2px', 'card-radius'=>'2px', 'button-radius'=>'2px', 'modal-radius'=>'3px',
                    'panel-paint'=>'linear-gradient(180deg, rgb(255 255 255 / 3%), transparent 9rem), linear-gradient(180deg, #101b2a, var(--atf-color-page-subtle, #0b1422) 44%, #080f1b)',
                    'separator-paint'=>'linear-gradient(90deg, transparent, color-mix(in srgb, var(--atf-color-border-strong, #607089), transparent 45%) 26%, color-mix(in srgb, var(--atf-separator-color, var(--atf-theme-accent-light, var(--atf-theme-accent, #a76af2))) clamp(0%, calc(62% * var(--atf-theme-glow-strength, 1)), 100%), #8a96a6) 50%, color-mix(in srgb, var(--atf-color-border-strong, #607089), transparent 45%) 74%, transparent)',
                    'button-surface'=>'linear-gradient(180deg, color-mix(in srgb, var(--atf-theme-accent-light, var(--atf-theme-accent, #a76af2)), white 14%), var(--atf-theme-accent, #a76af2) 52%, color-mix(in srgb, var(--atf-theme-accent, #a76af2), #100a1c 32%))',
                    'button-border'=>'color-mix(in srgb, var(--atf-theme-accent, #a76af2), #c2c8ce 34%)',
                    'button-secondary-surface'=>'linear-gradient(180deg, color-mix(in srgb, var(--atf-color-surface-raised, #293545), #c2c8ce 10%), var(--atf-color-surface-raised, #293545) 46%, color-mix(in srgb, var(--atf-color-surface-raised, #293545), black 34%))',
                ],
                'css'=>['assets/gothic.css'],
                // ATF-VF-01-R1: repeating horizontal plaques removed from ornate;
                // vertical overlays are organic carved drops (sprite side-insert);
                // statistics keeps a single central top ornament by composition need.
                'compositions'=>[
                    'ornate'=>[
                        ['edge', 'top'],
                        ['edge', 'bottom atf-frame__edge--start'],
                        ['edge', 'bottom atf-frame__edge--end'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                        ['crest', 'top'],
                        ['clasp', 'bottom'],
                    ],
                    'pun'=>[
                        ['edge', 'top'], ['edge', 'bottom'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                    ],
                    'statistics'=>[
                        ['edge', 'top'],
                        ['edge', 'bottom atf-frame__edge--start'],
                        ['edge', 'bottom atf-frame__edge--end'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                        ['insert', 'top atf-frame__center'],
                        ['clasp', 'bottom'],
                    ],
                    'navigation'=>[
                        ['edge', 'top'],
                        ['edge', 'bottom atf-frame__edge--start'],
                        ['edge', 'bottom atf-frame__edge--end'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                        ['clasp', 'top'], ['clasp', 'bottom'],
                    ],
                ],
            ],
            'header'=>$header,
            'baseline'=>[
                'design'=>['sprite'=>['file'=>'warp.svg', 'prefix'=>'atf-warp-'], 'frames'=>$frames, 'tokens'=>[]],
                'header'=>$header,
            ],
        ],
        'grimdark'=>[
            'label'=>af_atf_visual_family_label('grimdark'), 'ready'=>false,
            'design'=>[
                'sprite'=>['file'=>'grimdark.svg', 'prefix'=>'atf-grimdark-'],
                'frames'=>$frames, 'css'=>['assets/grimdark.css'],
                // ATF-VF-02-R1: monotype plaques inherited from Gothic removed;
                // verticals are independent (rail column + banner drop); statistics
                // keeps a single central plaque by composition need.
                'compositions'=>[
                    'ornate'=>[
                        ['edge', 'top'],
                        ['edge', 'bottom atf-frame__edge--start'],
                        ['edge', 'bottom atf-frame__edge--end'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                        ['crest', 'top'],
                        ['clasp', 'bottom'],
                    ],
                    'pun'=>[
                        ['edge', 'top'], ['edge', 'bottom'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                    ],
                    'statistics'=>[
                        ['edge', 'top'],
                        ['edge', 'bottom atf-frame__edge--start'],
                        ['edge', 'bottom atf-frame__edge--end'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                        ['insert', 'top atf-frame__center'],
                        ['clasp', 'bottom'],
                    ],
                    'navigation'=>[
                        ['edge', 'top'],
                        ['edge', 'bottom atf-frame__edge--start'],
                        ['edge', 'bottom atf-frame__edge--end'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                        ['clasp', 'top'], ['clasp', 'bottom'],
                    ],
                ],
            ],
            'header'=>$header,
        ],
        'cyberpunk'=>[
            'label'=>af_atf_visual_family_label('cyberpunk'), 'ready'=>false,
            'design'=>[
                'sprite'=>['file'=>'cyberpunk.svg', 'prefix'=>'atf-cyberpunk-'],
                'frames'=>$frames, 'css'=>['assets/cyberpunk.css'],
                // ATF-VF-00-R2: family-owned composition. Asymmetric insert
                // count/positions, one side insert, no forced central crystal;
                // chamfered corner junction lives in cyberpunk.css geometry.
                // ATF-VF-04-R1: category is a HUD separator line with tech ends;
                // no mandatory central gem anywhere in the family.
                'compositions'=>[
                    'category'=>[
                        ['category-end', 'left'], ['category-end', 'right'],
                    ],
                    'ornate'=>[
                        ['edge', 'top'],
                        ['edge', 'bottom atf-frame__edge--start'],
                        ['edge', 'bottom atf-frame__edge--end'],
                        ['vertical', 'left'],
                        ['vertical', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                        ['insert', 'top atf-frame__center', 'left:22%;width:min(96px,14%)'],
                        ['insert', 'top atf-frame__center', 'left:74%;width:min(72px,10%)'],
                        ['insert', 'bottom atf-frame__center', 'left:46%;width:min(88px,12%)'],
                        ['side-insert', 'left'],
                        ['crest', 'top'],
                        ['clasp', 'bottom'],
                    ],
                ],
            ],
            'header'=>$header,
        ],
        'astral'=>[
            'label'=>af_atf_visual_family_label('astral'), 'ready'=>false,
            'design'=>[
                'sprite'=>['file'=>'astral.svg', 'prefix'=>'atf-astral-'],
                'frames'=>$frames, 'css'=>['assets/astral.css'],
            ],
            'header'=>$header,
        ],
        'fantasy'=>[
            'label'=>af_atf_visual_family_label('fantasy'), 'ready'=>false,
            'design'=>[
                'sprite'=>['file'=>'fantasy.svg', 'prefix'=>'atf-fantasy-'],
                'frames'=>$frames, 'css'=>['assets/fantasy.css'],
                // ATF-VF-03-R1: organic composition — no repeating plaques or
                // couplings; verticals are independent (rail column + hanging
                // sprig); statistics keeps a single leaf spray by composition need.
                'compositions'=>[
                    'ornate'=>[
                        ['edge', 'top'],
                        ['edge', 'bottom atf-frame__edge--start'],
                        ['edge', 'bottom atf-frame__edge--end'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                        ['crest', 'top'],
                        ['clasp', 'bottom'],
                    ],
                    'pun'=>[
                        ['edge', 'top'], ['edge', 'bottom'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                    ],
                    'statistics'=>[
                        ['edge', 'top'],
                        ['edge', 'bottom atf-frame__edge--start'],
                        ['edge', 'bottom atf-frame__edge--end'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                        ['insert', 'top atf-frame__center'],
                        ['clasp', 'bottom'],
                    ],
                    'navigation'=>[
                        ['edge', 'top'],
                        ['edge', 'bottom atf-frame__edge--start'],
                        ['edge', 'bottom atf-frame__edge--end'],
                        ['vertical', 'left'], ['vertical', 'right'],
                        ['side-insert', 'left'], ['side-insert', 'right'],
                        ['corner', 'tl'], ['corner', 'tr'], ['corner', 'bl'], ['corner', 'br'],
                        ['clasp', 'top'], ['clasp', 'bottom'],
                    ],
                ],
            ],
            'header'=>$header,
        ],
        'minimal'=>[
            'label'=>af_atf_visual_family_label('minimal'), 'ready'=>false,
            // ATF-VF-06.1: CSS-only composition. No sprite and no SVG stubs: every
            // role resolves through the renderer's plain CSS contour; separators
            // stay CSS gradients. Shared stroke icons come from the Gothic library.
            'design'=>[
                'sprite'=>null,
                'css_only'=>true,
                'frames'=>[
                    'page'=>'pun', 'category'=>'separator', 'forum'=>'card', 'card'=>'card', 'statistics'=>'statistics',
                    'metric'=>'metric', 'navigation'=>'navigation', 'drawer'=>'compact', 'modal'=>'modal',
                    'separator'=>'separator', 'forum-status'=>'icon',
                ],
                'tokens'=>[
                    'frame-accent'=>'var(--atf-theme-accent, #a76af2)',
                    'frame-border'=>'var(--atf-color-border-strong, #607089)',
                    'frame-radius'=>'6px', 'card-radius'=>'6px', 'button-radius'=>'6px', 'modal-radius'=>'8px',
                    'panel-paint'=>'linear-gradient(180deg, color-mix(in srgb, var(--atf-color-surface, #101d2d), white 3%), var(--atf-color-surface, #101d2d) 42%, color-mix(in srgb, var(--atf-color-surface, #101d2d), black 7%))',
                    'card-surface'=>'var(--atf-color-surface, #101d2d)',
                    'card-border'=>'var(--atf-color-border, #3a485b)',
                    'separator-paint'=>'linear-gradient(90deg, transparent, var(--atf-color-border, #3a485b) 10%, color-mix(in srgb, var(--atf-color-border, #3a485b), var(--atf-separator-color, var(--atf-theme-accent, #a76af2)) 35%) 46%, color-mix(in srgb, var(--atf-color-border, #3a485b), var(--atf-separator-color, var(--atf-theme-accent, #a76af2)) 35%) 54%, var(--atf-color-border, #3a485b) 90%, transparent)',
                    'button-surface'=>'var(--atf-theme-accent-light, var(--atf-color-accent, #8fb7ff))',
                    'button-secondary-surface'=>'var(--atf-color-surface-raised, #293545)',
                    'modal-surface'=>'var(--atf-color-surface, #101d2d)',
                    'modal-border'=>'var(--atf-color-border, #3a485b)',
                    'modal-backdrop'=>'rgb(0 0 0 / 55%)',
                ],
                'css'=>['assets/minimal.css'],
            ],
            'header'=>[
                'frames'=>['outer'=>'card', 'block'=>'card'],
                'separator'=>'separator',
                'links'=>['style'=>'text', 'effect'=>'surface'],
                'buttons'=>['style'=>'button', 'effect'=>'surface'],
                'composition'=>[
                    'base'=>['anchor'=>'flow'],
                    'types'=>['banner'=>['zone'=>'hero'], 'links'=>['style'=>'transparent']],
                ],
                'decorative_areas'=>[
                    'rear'=>['above'=>'page-background', 'below'=>'rear-logo'],
                    'front'=>['above'=>'header-content', 'below'=>'frame-ornaments'],
                ],
            ],
        ],
    ];
}

/** Defaults preserve the already deployed Gothic artwork until an explicit approval. */
function af_atf_family_public_policy(): array
{
    $raw = json_decode((string)($GLOBALS['mybb']->settings['af_atf_visual_family_public'] ?? ''), true);
    return is_array($raw) && isset($raw['public']) && is_array($raw['public'])
        ? $raw : ['public'=>['gothic'], 'gothic_integrated'=>false];
}

function af_atf_ready_visual_families(): array
{
    $registry = af_atf_visual_family_registry();
    $policy = af_atf_family_public_policy();
    $public = array_intersect_key(af_atf_previewable_visual_families(),
        array_fill_keys(array_filter($policy['public'], 'is_string'), true));
    if (in_array('gothic', $policy['public'], true)
        && (empty($policy['gothic_integrated']) || !isset($public['gothic']))) {
        $public['gothic'] = $registry['gothic'];
    }
    return $public ?: ['gothic'=>$registry['gothic']];
}

/** A technical preview depends on the installed, readable packaged resources. */
function af_atf_previewable_visual_families(): array
{
    static $available;
    if ($available !== null) return $available;
    return $available = array_filter(af_atf_visual_family_registry(), static function (array $profile): bool {
        if (!isset($profile['design'], $profile['header'])) return false;
        $design = $profile['design'];
        $files = $design['css'] ?? [];
        if (empty($design['css_only'])) {
            if (empty($design['sprite']['file'])) return false;
            $files[] = 'assets/frames/'.$design['sprite']['file'];
        }
        foreach ($files as $file) {
            if (!is_file(__DIR__.'/'.$file) || !is_readable(__DIR__.'/'.$file) || !filesize(__DIR__.'/'.$file)) return false;
        }
        return true;
    });
}

/** Use the same module ACL as the ACP route, including MyBB's super-admin override. */
function af_atf_can_preview_families(): bool
{
    global $mybb;
    $uid = (int)($mybb->user['uid'] ?? 0);
    if (!$uid) return false;
    if (is_super_admin($uid)) return true;
    if (empty($mybb->usergroup['cancp'])) return false;
    $file = af_admin_absdir().'/inc/functions.php';
    if (!function_exists('get_admin_permissions') && is_readable($file)) require_once $file;
    return function_exists('get_admin_permissions')
        && !empty(get_admin_permissions($uid)['advancedfunctionality']['index']);
}

/** Bind the preview to the current account and MyBB front-end session. */
function af_atf_family_preview_signature(string $payload): string
{
    global $mybb, $session;
    $loginKey = (string)($mybb->user['loginkey'] ?? '');
    $sid = defined('IN_ADMINCP') ? ($mybb->cookies['sid'] ?? '') : ($session->sid ?? '');
    if ($loginKey === '' || !is_string($sid) || $sid === '' || $sid === '0') return '';
    return hash_hmac('sha256', $payload.':'.(int)$mybb->user['uid'].':'.$sid, $loginKey);
}

function af_atf_visual_family_live_preview(): ?string
{
    static $resolved = false, $id = null;
    if ($resolved) return $id;
    $resolved = true;
    global $mybb;
    if (!af_adaptivethemeframework_presentation_is_active()) return null;
    $raw = $mybb->cookies['atf_vf_preview'] ?? '';
    if (!is_string($raw) || !preg_match('/^([a-z]+):([0-9]{1,12}):([a-f0-9]{64})$/D', $raw, $matches)) return null;
    [, $family, $expiry, $signature] = $matches;
    $expected = af_atf_family_preview_signature($family.':'.$expiry);
    if ((int)$expiry < TIME_NOW || $expected === '' || !hash_equals($expected, $signature)
        || !af_atf_can_preview_families() || !isset(af_atf_previewable_visual_families()[$family])) return null;
    return $id = $family;
}

function af_atf_family_preview_endpoint(): string
{
    return rtrim((string)$GLOBALS['mybb']->settings['bburl'], '/').'/misc.php?action=atf_family_preview';
}

/** MyBB uses different CSRF tokens in ACP and on the front end. */
function af_atf_family_acp_ticket(string $family, string $expiry): string
{
    global $mybb;
    $key = (string)($mybb->user['loginkey'] ?? '');
    $secret = (string)($mybb->settings['internal']['encryption_key'] ?? '');
    return $key === '' || $secret === '' ? '' : hash_hmac('sha256',
        'atf-acp-preview:'.$family.':'.$expiry.':'.(int)$mybb->user['uid'].':'.$key, $secret);
}

function af_atf_family_preview_request(): void
{
    global $mybb;
    $id = $mybb->get_input('family');
    $payload = $id.':'.(TIME_NOW + 7200);
    $signature = af_atf_family_preview_signature($payload);
    $csrf = verify_post_check($mybb->get_input('my_post_key'), true);
    if (!$csrf && $id !== '') {
        $expiry = $mybb->get_input('ticket_expiry');
        $ticket = $mybb->get_input('ticket');
        if (ctype_digit($expiry) && (int)$expiry >= TIME_NOW && (int)$expiry <= TIME_NOW + 900 && $ticket !== '') {
            $csrf = hash_equals(af_atf_family_acp_ticket($id, $expiry), $ticket);
        }
    }
    if ($mybb->request_method !== 'post' || !af_atf_can_preview_families()
        || !af_adaptivethemeframework_presentation_is_active()
        || !$csrf
        || ($id !== '' && ($signature === '' || !isset(af_atf_previewable_visual_families()[$id])))) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: private, no-store');
        af_load_addon_lang('adaptivethemeframework', false);
        echo af_atf_header_lang('visual_family_unavailable');
        exit;
    }
    my_setcookie('atf_vf_preview', $id === '' ? '' : $payload.':'.$signature,
        $id === '' ? -3600 : -1, true, 'Lax');
    header('Cache-Control: private, no-store');
    if ($mybb->get_input('ajax') === '1') {
        http_response_code(204);
        exit;
    }
    header('Location: '.rtrim((string)$mybb->settings['bburl'], '/').'/index.php', true, 303);
    exit;
}

/** Previews (ACP documents and the admin live preview) see integrated designs. */
function af_atf_visual_family_preview_context(): bool
{
    return $GLOBALS['af_atf_family_render_preview'] ?? (defined('IN_ADMINCP') || af_atf_visual_family_live_preview() !== null);
}

/** Keep markup, assets and frame caches in the same mode throughout a preview document. */
function af_atf_with_family_render_mode(bool $preview, callable $render): void
{
    $previous = $GLOBALS['af_atf_family_render_preview'] ?? null;
    $GLOBALS['af_atf_family_render_preview'] = $preview;
    try {
        $render();
    } finally {
        if ($previous === null) unset($GLOBALS['af_atf_family_render_preview']);
        else $GLOBALS['af_atf_family_render_preview'] = $previous;
    }
}

function af_atf_default_visual_family(): string
{
    $requested = (string)($GLOBALS['mybb']->settings['af_atf_visual_family_default'] ?? '');
    $ready = af_atf_ready_visual_families();
    if (isset($ready[$requested])) return $requested;
    static $reported = false;
    if ($requested !== '' && !$reported) {
        $reported = true;
        error_log('[ATF] Configured default visual family unavailable; public fallback used.');
    }
    return (string)array_key_first($ready);
}

/** Resolve the account or guest preference without normalizing the stored selection. */
function af_atf_active_visual_family(): string
{
    if (isset($GLOBALS['af_atf_active_family'])) return $GLOBALS['af_atf_active_family'];
    $preview = af_atf_visual_family_live_preview();
    if ($preview !== null) return $GLOBALS['af_atf_active_family'] = $preview;
    $default = af_atf_default_visual_family();
    // Seed before calling providers that may read the current family from the hook.
    $GLOBALS['af_atf_active_family'] = $default;
    $preferences = function_exists('af_adaptivethemeframework_presentation_preferences')
        ? af_adaptivethemeframework_presentation_preferences() : [];
    $requested = $preferences['visual_family'] ?? '';
    $ready = af_atf_ready_visual_families();
    if (isset($ready[$requested])) return $GLOBALS['af_atf_active_family'] = $requested;
    if ($requested !== '') {
        error_log('[ATF] Visual family preference unavailable; default profile used.');
        return $default;
    }
    if (isset($GLOBALS['plugins'])) $requested = $GLOBALS['plugins']->run_hooks('af_atf_active_visual_family', $default);
    if (is_string($requested) && isset($ready[$requested])) $GLOBALS['af_atf_active_family'] = $requested;
    return $GLOBALS['af_atf_active_family'];
}

function af_atf_resolve_visual_family(?string $requested = null): array
{
    $registry = af_atf_visual_family_registry();
    $requested = $requested === null || $requested === '' ? af_atf_active_visual_family() : $requested;
    $allowed = af_atf_ready_visual_families();
    $preview = af_atf_visual_family_preview_context();
    if ($preview) $allowed += af_atf_previewable_visual_families();
    $id = isset($allowed[$requested]) ? $requested : af_atf_default_visual_family();
    $profile = $registry[$id];
    if ($id !== 'gothic') {
        $profile['header'] = array_replace_recursive($registry['gothic']['header'], $profile['header']);
    }
    // Public documents keep the approved baseline until manual acceptance; a single
    // effective profile per document means one frame per component, never both.
    if (isset($profile['baseline']) && (!isset(af_atf_previewable_visual_families()[$id])
        || (!$preview && empty(af_atf_family_public_policy()['gothic_integrated'])))) {
        $profile['design'] = $profile['baseline']['design'];
        $profile['header'] = $profile['baseline']['header'];
    }
    return ['id'=>$id] + $profile;
}

function af_atf_family_thumbnail(string $id): string
{
    if (!isset(af_atf_visual_family_registry()[$id])) return '';
    $path = '/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/family-thumbnails/'.$id.'.svg';
    return '<img class="af-atf-family-thumb" loading="lazy" decoding="async" alt="" src="'
        .htmlspecialchars_uni(af_asset_build_url($path)).'">';
}

function af_atf_family_controls(): string
{
    global $mybb;
    if (!af_adaptivethemeframework_presentation_is_active()) return '';
    af_load_addon_lang('adaptivethemeframework', false);
    $e = 'htmlspecialchars_uni';
    $t = 'af_atf_header_lang';
    $public = af_atf_ready_visual_families();
    $admin = af_atf_can_preview_families();
    $choices = $admin ? $public + af_atf_previewable_visual_families() : $public;
    $active = af_atf_active_visual_family();
    $preview = af_atf_visual_family_live_preview();
    $css = '/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/family-cards.css';
    $html = '<link rel="stylesheet" href="'.$e(af_asset_build_url($css)).'">'
        .'<form class="af-atf-family-controls" data-atf-family-controls method="post" action="'.$e(af_atf_family_preview_endpoint()).'">'
        .'<input type="hidden" name="my_post_key" value="'.$e((string)$mybb->post_code).'">'
        .'<fieldset><legend>'.$e($t('vf_composition')).'</legend><p>'.$e($t('vf_choose')).'</p><div class="af-atf-family-grid">';
    foreach ($choices as $id => $profile) {
        $selected = $id === $active;
        $experimental = !isset($public[$id]);
        $html .= '<button type="button" class="af-atf-family-card" aria-pressed="'.($selected ? 'true' : 'false').'" '
            .($experimental ? 'data-atf-family-preview' : 'data-atf-family-save').'="'.$e($id).'">'
            .af_atf_family_thumbnail($id).'<span>'.$e($profile['label']).'</span>'
            .($experimental ? '<small>'.$e($t('vf_unpublished_hint')).'</small>' : '').'</button>';
    }
    $html .= '</div><div class="af-atf-family-actions"><span>'.$e($t('vf_selected', af_atf_visual_family_label($active))).'</span>'
        .'<button type="button" data-atf-family-save="">'.$e($t('vf_default')).'</button>';
    if ($admin && empty(af_atf_family_public_policy()['gothic_integrated']) && isset(af_atf_previewable_visual_families()['gothic'])) {
        $html .= '<button type="button" data-atf-family-preview="gothic">'.$e($t('vf_preview').' · '.af_atf_visual_family_label('gothic')).'</button>';
    }
    if ($preview !== null) $html .= '<button type="button" data-atf-family-preview="">'.$e($t('vf_stop')).'</button>';
    if (count($public) < count(af_atf_previewable_visual_families())) {
        $html .= '<small>'.$e($t('vf_availability_hint')).'</small>';
    }
    return $html.'</div><p role="status" aria-live="polite"></p></fieldset></form>';
}

/** Attach an already resolved family to a full document, including isolated previews. */
function af_atf_mount_visual_family(string &$page, ?string $requested = null): void
{
    $family = af_atf_resolve_visual_family($requested);
    $id = $family['id'];
    $page = (string)preg_replace_callback('~<html(?=[\s>])[^>]*>~i', static function (array $match) use ($id): string {
        $root = preg_replace('~\sdata-atf-visual-family=(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $match[0]);
        return substr($root, 0, -1).' data-atf-visual-family="'.$id.'">';
    }, $page, 1);

    // Values are trusted CSS from the registry. No user preferences or content are serialized here.
    $tokens = '';
    foreach ($family['design']['tokens'] ?? [] as $name => $value) {
        $tokens .= '--atf-family-'.$name.':'.$value.';';
    }
    // Family stylesheets ship as file links of the effective profile only, so the
    // baseline public document never loads preview styles and nothing enters the
    // shared theme stylesheet cache.
    $links = '';
    foreach ($family['design']['css'] ?? [] as $file) {
        $path = 'inc/plugins/advancedfunctionality/addons/adaptivethemeframework/'.$file;
        if (is_file(MYBB_ROOT.$path)) {
            $links .= '<link rel="stylesheet" href="'.htmlspecialchars_uni(af_asset_build_url('/'.$path).'&atf='.rawurlencode(AF_ADAPTIVETHEMEFRAMEWORK_VERSION)).'">';
        }
    }
    if ($tokens !== '' || $links !== '') {
        $page = (string)preg_replace_callback('~</head>~i',
            static fn() => $links.($tokens === '' ? '' : '<style data-atf-family-tokens>html[data-atf-visual-family="'.$id.'"] > body.atf-active{'
                .$tokens.'}</style>').'</head>', $page, 1);
    }

    // Reserved independently of images, page backgrounds and the family sprite.
    // Empty layers are hidden; they contribute neither layout nor interaction.
    if (!preg_match('~<body\b[^>]*\sdata-af-layout=(["\'])content-only\1~i', $page)) {
        $page = (string)preg_replace_callback('~</body>~i', static fn() =>
            '<div data-atf-seasonal-layer="rear" aria-hidden="true" inert></div>'
            .'<div data-atf-seasonal-layer="front" aria-hidden="true" inert></div></body>', $page, 1);
    }
}
