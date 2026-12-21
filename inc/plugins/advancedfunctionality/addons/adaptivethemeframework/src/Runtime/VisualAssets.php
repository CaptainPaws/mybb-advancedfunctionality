<?php
declare(strict_types=1);

namespace ATF\Runtime;

use ATF\Tokens\Resolver;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class VisualAssets
{
    private const FILES = ['css'=>'assets/studio-visual.css','js'=>'assets/studio-visual.js'];

    public static function enabled(): bool
    {
        return !defined('IN_ADMINCP') && defined('ATF_VISUAL_API_ENABLED') && ATF_VISUAL_API_ENABLED === true;
    }

    private static function components(array $rendered): array
    {
        $active = [];
        foreach ($rendered as $identity) {
            $component = $GLOBALS['af_adaptivethemeframework_components'][$identity] ?? null;
            if (isset($component['atf_visual_v1']) && af_adaptivethemeframework_owner_is_enabled($component['owner'])) {
                $active[$component['atf_visual_v1']['id']] = $component['slot'] === 'footer.modals';
            }
        }
        require_once dirname(__DIR__).'/Components/VisualContract.php';
        foreach ($GLOBALS['af_atf_visual_native_rendered'] ?? [] as $id=>$owner) {
            if (!af_adaptivethemeframework_owner_is_enabled($owner)) continue;
            $modal = in_array($id,['atf.modal.host','atf.modal.dialog','atf.menu.drawer','atf.alerts','atf.messenger.modal'],true);
            $active[$id] = $modal;
            $shared = \ATF\Components\VisualContract::nativeShared($id);
            if ($shared !== null) $active[$shared] = ($active[$shared] ?? true) && $modal;
        }
        return $active;
    }

    /** Fragment markup carries only the rule for the registered component it renders. */
    public static function effectAttributes(string $id): string
    {
        if (!self::enabled()) return '';
        require_once __DIR__.'/Panel.php';
        $build = Panel::document();
        $rule = $build['animations'][$id] ?? null;
        if (!is_array($rule)) return '';
        return ' data-atf-managed-family="'.htmlspecialchars_uni($build['slug']).'"
            data-atf-managed-rule="'.htmlspecialchars_uni(json_encode($rule,JSON_THROW_ON_ERROR)).'"';
    }

    /** Full views and fragments resolve the same AF-owned asset URLs. */
    public static function collect(string $family, string $response, array $rendered): array
    {
        if (!self::enabled() || !function_exists('af_frontend_asset_allowed')
            || !in_array($response, ['document','fragment','modal'], true) || $family !== af_atf_active_visual_family()) {
            return [];
        }
        $active = self::components($rendered);
        if (!$active) return [];
        $facts = ['atf_visual'=>true, 'components'=>array_keys($active),'family'=>$family,'response'=>$response];
        $assets = [];
        foreach (self::FILES as $type=>$file) {
            if (!af_frontend_asset_allowed('adaptivethemeframework',$file,null,$facts)) return [];
            if (!is_readable(dirname(__DIR__, 2).'/'.$file)) {
                error_log('[ATF] atf.visual_asset_missing '.$file);
                return [];
            }
            $path = '/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/'.$file;
            $url = af_asset_build_url($path);
            if ($url === '') return [];
            $assets[$type] = $url;
        }
        return $assets;
    }

    /** Late response-aware hook. Ownership and URL generation remain in AF. */
    public static function document(string $family, array $rendered, string $page = ''): string
    {
        static $sent = false;
        if ($sent || str_contains($page, 'data-atf-visual-config')
            || !($assets = self::collect($family,'document',$rendered))) return '';
        if (!in_array(false, self::components($rendered), true)) {
            $style = '<template data-atf-visual-modal-css><link rel="stylesheet" href="'
                .htmlspecialchars_uni($assets['css']).'"></template>';
        } else {
            $style = str_contains($page,self::FILES['css']) ? ''
                : '<link rel="stylesheet" href="'.htmlspecialchars_uni($assets['css']).'">';
        }
        require_once __DIR__.'/Panel.php';
        $published = Panel::document();
        $policy = [
            'suppressDecorative'=>Safety::mode() !== 'normal',
            'motion'=>$published['motion'] ?? 'moderate',
            'managedFamily'=>$published['slug'] ?? '',
            'managedAnimation'=>array_intersect_key($published['animations'] ?? [],self::components($rendered)),
        ];
        $sent = true;
        return self::config($family,$policy).$style.(str_contains($page,self::FILES['js']) ? ''
            : '<script defer src="'.htmlspecialchars_uni($assets['js']).'"></script>');
    }

    private static function config(string $family, array $preview = []): string
    {
        global $lang;
        require_once dirname(__DIR__).'/Tokens/Resolver.php';
        $tokens = [];
        foreach (Resolver::core() as $id=>$rule) {
            if (isset($rule['css'])) $tokens[$id] = [$rule['css'],isset($rule['target'])];
        }
        $messages = [];
        foreach (['mount','update','dispose','effect','asset','listener','active_components','assets','cssBytes','activeEffects','components'] as $key) {
            $name = 'atf_visual_'.$key;
            $messages[$key] = $lang->{$name} ?? '';
        }
        $messages['preview_overflow'] = $lang->atf_studio_panel_forum_preview_overflow ?? '';
        $messages['preview_clipped'] = $lang->atf_studio_panel_forum_preview_clipped ?? '';
        foreach (['contrast','contrast_manual','focus','motion_budget','overlap'] as $code) {
            $messages[$code] = $lang->{'atf_studio_panel_policy_'.$code} ?? '';
        }
        $config = ['family'=>$family,'tokens'=>$tokens,'messages'=>$messages] + $preview;
        return '<meta data-atf-visual-config="'.htmlspecialchars_uni(json_encode($config, JSON_THROW_ON_ERROR)).'">';
    }

    /** Packaged managed script inside an opaque-origin ACP sandbox, never Trusted JS. */
    public static function preview(string $family, bool $header = false,array $animations = []): array
    {
        if (!defined('IN_ADMINCP') || !\ATF\Application\StudioV1::allowed('preview')) return [];
        $script = file_get_contents(dirname(__DIR__, 2).'/'.self::FILES['js']);
        if (!$script || stripos($script,'</script') !== false) return [];
        global $mybb;
        $url = parse_url((string)($mybb->settings['bburl'] ?? ''));
        $channel = bin2hex(random_bytes(16));
        $preview = [];
        if (isset($url['host'], $url['scheme']) && in_array($url['scheme'], ['https','http'], true)) {
            $preview = ['channel'=>$channel, 'origin'=>$url['scheme'].'://'.$url['host']
                .(isset($url['port']) ? ':'.$url['port'] : '')];
        }
        $scripts = [$script];
        if ($header) {
            $zones = file_get_contents(dirname(__DIR__,2).'/assets/header-zones.js');
            if ($zones && stripos($zones,'</script') === false) $scripts[] = $zones;
        }
        $source = self::config($family,$preview + ['managedAnimation'=>$animations]);
        $csp = [];
        foreach ($scripts as $bytes) {
            $csp[] = "'sha256-".base64_encode(hash('sha256',$bytes,true))."'";
            $source .= '<script>'.$bytes.'</script>';
        }
        return ['source'=>$source,'channel'=>$preview['channel'] ?? '', 'csp'=>implode(' ',$csp)];
    }
}
