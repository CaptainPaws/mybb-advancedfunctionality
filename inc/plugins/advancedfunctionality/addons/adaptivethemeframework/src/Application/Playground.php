<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_Adaptivethemeframework as Admin;
use AF_Admin_UI as UI;
use ATF\Components\VisualContract;
use ATF\Tokens\Styles;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

require_once dirname(__DIR__).'/Components/VisualContract.php';
require_once __DIR__.'/ForumPreview.php';

final class Playground
{
    public const DEFAULT_SCENARIO = 'index-grid';

    private const WIDTHS = ['1920','1440','1200','1024','834','768','480','390','375','320'];

    private static function catalog(): array
    {
        return array_filter(VisualContract::catalog(), static fn(array $entry): bool => $entry['active'] && $entry['preview']);
    }

    public static function palettes(?array $view): array
    {
        if (!$view || !StudioV1::allowed('assets') || !defined('ATF_CATALOG_SCHEMA_ENABLED')
            || ATF_CATALOG_SCHEMA_ENABLED !== true) return [];
        global $db;
        require_once dirname(__DIR__).'/Assets/Catalog.php';
        require_once dirname(__DIR__).'/Assets/Compatibility.php';
        $catalog = new \ATF\Assets\Catalog($db);
        $matrix = (new \ATF\Assets\Compatibility($catalog))->matrix($view['familyId'], true);
        $presets = af_atf_config_library('presets')['library']['records'];
        $choices = [];
        foreach ($matrix as $id=>$entry) {
            if (!$entry['selectable'] || $entry['role'] !== 'palette') continue;
            $passport = json_decode($catalog->revision($id)['passport_json'], true, 64, JSON_THROW_ON_ERROR);
            $record = $presets[$entry['legacyKey']] ?? null;
            if ($entry['legacyKey'] !== null && (empty($record['enabled']))) continue;
            $name = $record ? af_atf_preset_theme($record, false)['label'] : $passport['name'];
            $accent = $entry['palettePatch']['color.accent'] ?? $passport['colors']['color.accent'] ?? '';
            $choices[$id] = ['name'=>$name,'accent'=>af_atf_preset_hex($accent) ? $accent : ''];
        }
        return $choices;
    }

    private static function selection(object $request, array $catalog, ?array $view): array
    {
        $id = $request->get_input('component');
        if (!isset($catalog[$id])) $id = isset($catalog['atf.studio.card']) ? 'atf.studio.card' : (array_key_first($catalog) ?? '');
        $contract = $catalog[$id]['contract'] ?? [];
        $choices = ['scenario'=>[...ForumPreview::scenarios(),'component'],'component'=>array_keys($catalog),
            'variants'=>$contract['variants'] ?? [],'sizes'=>$contract['sizes'] ?? [],'states'=>$contract['states'] ?? [],
            'state2'=>['',...array_values(array_intersect($contract['states'] ?? [],['hover','active','focus','focus-visible']))],
            'width'=>self::WIDTHS,'personal'=>['configured','adaptive','personal','opt-out'],
            'motion'=>['full','moderate','minimal'],'frameFamily'=>['auto','none',...array_keys(af_atf_previewable_visual_families())]];
        $values = [];
        foreach ($choices as $name=>$options) {
            $value = $request->get_input($name);
            $values[$name] = in_array($value,$options,true) ? $value : ($name === 'component' ? $id
                : ($name === 'width' ? '1440' : ($options[0] ?? '')));
        }
        $width = $request->get_input('viewportWidth',\MyBB::INPUT_INT);
        $container = $request->get_input('containerWidth',\MyBB::INPUT_INT);
        $family = $values['frameFamily'];
        if (in_array($family,['auto','none'],true)) {
            $family = 'minimal';
            foreach ($values['frameFamily'] === 'none' ? [] : array_reverse($view['lineage'] ?? []) as $entry) {
                $config = $entry->config();
                $candidate = $config->compatibility->legacyVisualFamily ?? $config->id;
                if (isset(af_atf_previewable_visual_families()[$candidate])) {
                    $family = $candidate;
                    break;
                }
            }
        }
        return ['choices'=>$choices,'values'=>$values,'contract'=>$contract,'family'=>$family,
            'viewport'=>$width ? max(240,min(2560,$width)) : (int)$values['width'],
            'container'=>$container ? max(120,min(2560,$container)) : 0,
            'customViewport'=>$width ? max(240,min(2560,$width)) : 0];
    }

    public static function navigation(int $snapshot): void
    {
        $url = static fn(string $scenario): string => UI::e(Admin::url('studio',['snapshot'=>$snapshot,'scenario'=>$scenario]));
        echo '<details data-atf-preview-pages open><summary>'.StudioText::label('forum_preview_pages').'</summary><div>';
        foreach (ForumPreview::scenarios() as $scenario) {
            $label = StudioText::label('forum_preview_'.str_replace('-','_',$scenario));
            if (ForumPreview::active($scenario)) {
                echo '<a data-atf-preview-page="'.$scenario.'" href="'.$url($scenario).'">'.$label.'</a>';
            } else {
                echo '<span>'.$label.' · '.StudioText::label('forum_preview_owner_disabled').'</span>';
            }
        }
        echo '</div></details>';
        if (self::catalog()) {
            echo '<a data-atf-preview-page="component" href="'.$url('component').'">'
                .StudioText::label('forum_preview_playground').'</a>';
        }
    }

    public static function render(object $request,int $snapshot,?array $view): void
    {
        global $lang, $mybb;
        $catalog = self::catalog();
        $selection = self::selection($request,$catalog,$view);
        $scenario = $selection['values']['scenario'];
        $component = $scenario === 'component';
        echo '<h2 data-atf-preview-title data-forum="'.StudioText::label('forum_preview_forum_tool')
            .'" data-playground="'.StudioText::label('forum_preview_playground').'">'
            .StudioText::label($component ? 'forum_preview_playground' : 'forum_preview_forum_tool').'</h2>';
        echo '<p data-atf-preview-coverage data-forum="'.StudioText::label('forum_preview_safe_models')
            .'" data-playground="'.StudioText::label('forum_preview_isolated_model')
            .'" data-modal="'.StudioText::label('forum_preview_modal_model').'">'
            .StudioText::label($component ? 'forum_preview_isolated_model'
                : ($scenario === 'modal' ? 'forum_preview_modal_model' : 'forum_preview_safe_models')).'</p>';
        echo '<form method="get" class="af-acp-panel" data-atf-playground="'
            .UI::e(Admin::url('studio_v1',['studio_action'=>'component.fragment'])).'" data-atf-preview-url="'
            .UI::e(Admin::url('studio_v1')).'" data-atf-preview-key="'.UI::e($mybb->post_code).'">'
            .'<input type="hidden" name="scenario" value="'.UI::e($scenario).'">
            <input type="hidden" name="module" value="advancedfunctionality">
            <input type="hidden" name="af_view" value="adaptivethemeframework">
            <input type="hidden" name="atf_tab" value="studio">
            <input type="hidden" name="snapshot" value="'.$snapshot.'">';
        require_once __DIR__.'/ComponentEditor.php';
        $renderSelect = static function (string $name) use ($catalog, $selection, $lang): string {
            $key = 'atf_visual_field_'.$name;
            $html = '<label>'.UI::e(match ($name) {
                'state2'=>StudioText::raw('visual_secondary'),'personal'=>StudioText::raw('policy_personal'),
                'motion'=>StudioText::raw('policy_motion'),default=>(string)$lang->{$key}
            }).' <select name="'.$name.'">';
            foreach ($selection['choices'][$name] as $option) {
                $disabled = false;
                $label = $option !== '' ? $option : '—';
                if ($name === 'component') {
                    $label = ComponentEditor::name($option,$catalog[$option]['contract']);
                } elseif ($name === 'frameFamily') {
                    $label = match ($option) {
                        'auto'=>StudioText::raw('forum_preview_family_auto'),
                        'none'=>$lang->atf_visual_scenario_none,
                        default=>af_atf_visual_family_label($option),
                    };
                }
                $html .= '<option value="'.UI::e($option).'"'.($selection['values'][$name] === $option ? ' selected' : '')
                    .($disabled ? ' disabled' : '').'>'.UI::e($label).'</option>';
            }
            return $html.'</select></label>';
        };
        echo '<div class="atf-studio-toolbar" aria-label="'.StudioText::label('playground_group_size').'">';
        foreach ([1440=>'desktop',834=>'tablet',390=>'mobile',320=>'mobile'] as $width=>$device) {
            echo '<button type="button" data-atf-preview-width="'.$width.'" aria-pressed="'
                .($selection['viewport'] === $width ? 'true' : 'false').'">'.StudioText::label('forum_preview_'.$device)
                .' · '.$width.'</button>';
        }
        echo '<output data-atf-preview-current-width>'.$selection['viewport'].' px</output>'
            .'<button type="button" data-atf-preview-zoom="fit" aria-pressed="true">'.StudioText::label('forum_preview_zoom_fit').'</button>'
            .'<button type="button" data-atf-preview-zoom="actual" aria-pressed="false">100%</button>'
            .'<button type="button" data-atf-zoom-step="-5" aria-label="'.StudioText::label('zoom_out').'">−</button>'
            .'<input type="range" min="25" max="200" step="5" value="100" data-atf-zoom-range aria-label="'.StudioText::label('zoom_scale').'">'
            .'<button type="button" data-atf-zoom-step="5" aria-label="'.StudioText::label('zoom_in').'">+</button>'
            .'<output data-atf-zoom-percent>100%</output><button type="button" data-atf-preview-expand aria-pressed="false">'
            .StudioText::label('zoom_expand').'</button></div>';
        try { $palettes = self::palettes($view); }
        catch (\Throwable $error) { $palettes = []; }
        if ($palettes) {
            echo '<label>'.StudioText::label('library_presets').' <select name="previewPalette"><option value="">'
                .StudioText::label('preview_palette_default').'</option>';
            foreach ($palettes as $id=>$palette) {
                echo '<option value="'.$id.'"'.($id === $request->get_input('previewPalette', \MyBB::INPUT_INT) ? ' selected' : '').'>'
                    .UI::e($palette['name']).' · #'.$id.'</option>';
            }
            echo '</select></label>';
        }
        $groups = ['component'=>['component','variants','sizes','states','state2'],
            'size'=>['width'],'context'=>['motion','personal','frameFamily']];
        foreach ($groups as $group=>$names) {
            echo '<details class="atf-playground-options"'.($group === 'component'
                ? ' data-atf-component-fields'.($component ? ' open' : ' hidden') : '').'><summary>'
                .StudioText::label('playground_group_'.$group).'</summary><fieldset class="atf-playground-group"'
                .'><legend>'.StudioText::label('playground_group_'.$group).'</legend><div class="atf-studio-toolbar">';
            foreach ($names as $name) echo $renderSelect($name).' ';
            if ($group === 'size') {
                foreach (['viewportWidth'=>'customViewport','containerWidth'=>'container'] as $name=>$key) {
                    echo '<label>'.StudioText::label('forum_preview_'.$name).' <input type="number" name="'.$name.'" min="'
                        .($name === 'viewportWidth' ? '240' : '120').'" max="2560" value="'.($selection[$key] ?: '').'"></label> ';
                }
            }
            echo '</div></fieldset></details>';
        }
        echo '<div class="atf-studio-toolbar"><button>'.UI::e($lang->atf_visual_show).'</button> '
            .'<button type="button" data-atf-load-fragment'.($component ? '' : ' hidden').'>'
            .UI::e($lang->atf_studio_component_fragment).'</button>'
            .'<output aria-live="polite" data-atf-fragment-status data-loading="'.StudioText::label('forum_preview_loading')
            .'" data-error="'.StudioText::label('forum_preview_unavailable').'" data-stale="'
            .StudioText::label('forum_preview_stale').'" data-channel-error="'
            .StudioText::label('forum_preview_channel_unavailable').'"></output></div>'
            .'</form><output data-atf-layout-diagnostics aria-live="polite"></output>';
        try {
            $candidate = $request->get_input('previewPalette', \MyBB::INPUT_INT);
            $result = self::document($selection,$catalog,$view, isset($palettes[$candidate]) ? $candidate : 0);
            echo '<div class="atf-preview-viewport" tabindex="0" role="region" aria-label="'.StudioText::label('playground_group_size')
                .'"><iframe data-atf-token-preview data-atf-preview-scenario="'.UI::e($selection['values']['scenario'])
                .'" data-atf-framed-component="'.UI::e($result['framedComponent']).'" sandbox=""'
                .' width="'.$result['width'].'" title="'.StudioText::label($component ? 'forum_preview_playground' : 'forum_preview_forum_tool').'" srcdoc="'
                .htmlspecialchars($result['document'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                .'"></iframe></div><output data-atf-scenario-status aria-live="polite">'.implode(' · ',array_map([UI::class,'e'],$result['issues'])).'</output>';
        } catch (\Throwable $error) {
            $fault = Diagnostics::workspaceFault('preview',$error,['snapshot'=>$snapshot,'scenario'=>$selection['values']['scenario']]);
            echo '<div class="atf-preview-viewport"><iframe data-atf-token-preview sandbox="" hidden title="'
                .UI::e($lang->atf_visual_playground).'"></iframe></div><output data-atf-scenario-status aria-live="polite">'
                .StudioText::label('forum_preview_unavailable').' · '.UI::e($fault['diagnosticId']).'</output>';
        }
    }

    public static function card(array $view): string
    {
        $request = new class {
            public function get_input(string $key, int $type = 0): string|int
            {
                if ($type === \MyBB::INPUT_INT) return $key === 'viewportWidth' ? 420 : 0;
                return match ($key) {
                    'scenario'=>'component', 'component'=>'atf.studio.card', 'motion'=>'minimal', default=>'',
                };
            }
        };
        return self::request($request,$view)['document'];
    }

    public static function request(object $request, ?array $view): array
    {
        $catalog = self::catalog();
        $selection = self::selection($request,$catalog,$view);
        $palette = $request->get_input('previewPalette', \MyBB::INPUT_INT);
        if ($palette && !isset(self::palettes($view)[$palette])) throw new \DomainException('atf.invalid_palette');
        return self::document($selection,$catalog,$view,$palette) + [
            'options'=>array_intersect_key($selection['choices'],array_flip(['variants','sizes','states','state2'])),
            'values'=>array_intersect_key($selection['values'],array_flip(['component','scenario','variants','sizes','states','state2'])),
        ];
    }

    private static function document(array $selection,array $catalog,?array $view,int $palette = 0): array
    {
        global $lang;
        require_once dirname(__DIR__).'/Tokens/Styles.php';
        require_once dirname(__DIR__).'/Runtime/VisualAssets.php';
        require_once dirname(__DIR__).'/Components/Layout.php';
        $values = $selection['values'];
        $family = $selection['family'];
        $component = $values['scenario'] === 'component';
        $id = $values['component'];
        $role = $selection['contract']['frameRole'] ?? 'none';
        if ($values['frameFamily'] === 'none') $role = 'none';
        $preview = new ForumPreview($view,$family,$selection['viewport'],$selection['container'],$values['personal'],$palette);
        $config = $view['resolved'] ?? null;
        require_once __DIR__.'/Diagnostics.php';
        require_once __DIR__.'/ComponentEditor.php';
        $contracts = VisualContract::catalog();
        $warnings = $faults = [];
        $failed = static function (string $name,\Throwable $error) use (&$warnings,&$faults,$contracts,$view,$values): void {
            $fault = Diagnostics::workspaceFault('preview',$error,[
                'scenario'=>$values['scenario'],'component'=>$name,'familyId'=>$view['familyId'] ?? 0]);
            $fault['component'] = $name;
            $faults[] = $fault;
            $label = isset($contracts[$name]) ? ComponentEditor::name($name,$contracts[$name]['contract'])
                : StudioText::raw('workspace_preview_properties');
            $warnings[] = $fault['message'].' · '.$label.' · '.$fault['diagnosticId'];
        };
        if ($component) {
            if (!isset($catalog[$id])) throw new \DomainException('atf.preview_scenario_disabled');
            $states = array_values(array_unique(array_filter([$values['states'],$values['state2']])));
            $rules = [];
            $decoration = $config->templates->$id->decoration ?? null;
            if ($config) {
                try {
                    $candidate = \ATF\Components\Layout::effective($config,$id,$values['variants'],$values['sizes'],$states,
                        $selection['viewport'],$selection['container'] ?: $selection['viewport']);
                    $rules = \ATF\Components\Layout::properties($id,$candidate,$contracts,$config);
                    if ($decoration !== null) {
                        require_once dirname(__DIR__).'/Components/DecorMarkup.php';
                        \ATF\Components\DecorMarkup::validate($id,$decoration,$contracts);
                    }
                } catch (\DomainException|\TypeError|\ValueError $error) {
                    $decoration = null;
                    $failed($id,$error);
                }
            }
            $role = $values['frameFamily'] !== 'none' ? ($rules['frame'] ?? $role) : 'none';
            $markup = VisualContract::preview($id,$values['variants'],$values['sizes'],$values['states'],'document',
                $values['state2'] === $values['states'] ? '' : $values['state2'],
                $decoration);
            $result = $preview->component('<div data-atf-preview-fragment>'.ForumPreview::inert($markup).'</div>',$role,$rules);
        } else {
            $result = $preview->render($values['scenario']);
        }
        $slug = $config->id ?? $family;
        $css = file_get_contents(dirname(__DIR__,2).'/assets/studio-visual.css').$result['css'];
        $contracts = VisualContract::catalog();
        foreach ($contracts as $key=>$entry) {
            // Decorated compositions render in tree order; flat permutation rules would
            // conflict with slots nested inside decorative wrappers.
            if (isset($config->templates->$key->slots) && $entry['active']
                && !isset($config->templates->$key->decoration)) {
                try {
                    $css .= \ATF\Components\Layout::slots($key,$config->templates->$key->slots,$contracts);
                } catch (\DomainException|\TypeError|\ValueError $error) {
                    $failed($key,$error);
                }
            }
        }
        if ($config) {
            $textures = $preview->materialTextures();
            try {
                $css .= \ATF\Components\Recipe::familyStyles($config,'html[data-atf-build-family="'.$slug.'"] > body.atf-active',$textures);
            } catch (\DomainException|\TypeError|\ValueError $error) {
                $failed('family.material',$error);
            }
            $css .= \ATF\Components\Layout::styles($config,$contracts,$textures,false,$failed);
        }
        require_once dirname(__DIR__).'/Runtime/Safety.php';
        $extensionsEnabled = \ATF\Runtime\Safety::mode() === 'normal';
        $customStyles = '';
        if ($extensionsEnabled && !empty($config->extensions->css)) {
            require_once dirname(__DIR__).'/Expert/CssModules.php';
            try {
                foreach (\ATF\Expert\CssModules::compile($config->extensions->css,$slug,$contracts) as $key=>$rules) {
                    $customStyles .= '<style data-atf-expert-module="'.UI::e($key).'">'.$rules.'</style>';
                }
            } catch (\DomainException|\TypeError|\ValueError $error) {
                $failed('expert.css',$error);
            }
        }
        $tokenCss = $result['tokens'] ? Styles::rules('body.atf-active',$result['tokens'],null,null,false,$view['tokens'] ?? null) : '';
        if ($result['palette']) $tokenCss .= 'body.atf-active{--atf-theme-accent:var(--atf-color-accent);}';
        $css .= VisualContract::tokenCss($contracts,'body.atf-active');
        $css .= 'body.atf-active{margin:0;background-color:var(--atf-color-surface);color:var(--atf-color-text);'
            .'font-family:var(--atf-font-body,system-ui,sans-serif);'
            .'font-size:var(--atf-font-size-md,1rem);line-height:var(--atf-line-height,1.5)}'
            .'.atf-forum-preview-container{max-inline-size:100%;container-type:inline-size;margin-inline:auto}';
        if (isset($config->defaults->fonts) && is_object($config->defaults->fonts)) {
            require_once dirname(__DIR__).'/Assets/EditorFonts.php';
            $roles = $component && $selection['contract']['type'] === 'primitive' ? ['body'] : ['body','heading'];
            $faces = \ATF\Assets\EditorFonts::previewCss($config->defaults->fonts,$roles);
            $css .= $faces['css'];
            if ($faces['missing']) $result['issues'][] = (string)$lang->atf_visual_font_fallback;
        }
        if (stripos($css.$tokenCss,'</style') !== false) throw new \DomainException('atf.preview_styles');
        $animations = [];
        if ($config && $extensionsEnabled) {
            try { $animations = \ATF\Families\VisualPolicy::validate($config,VisualContract::catalog())['animations'] ?? []; }
            catch (\DomainException $error) { $result['issues'][] = StudioText::raw('policy_invalid').' · '.$error->getMessage(); }
        }
        $managed = \ATF\Runtime\VisualAssets::preview($family,$result['header'],$animations);
        $scripts = $managed['source'] ?? '';
        $hashes = $managed['csp'] ?? '';
        if (isset($view['scriptEffects'])) {
            $script = file_get_contents(dirname(__DIR__,2).'/assets/script-effects.js');
            if (!$script || stripos($script,'</script') !== false) throw new \DomainException('atf.preview_styles');
            $hashes .= " 'sha256-".base64_encode(hash('sha256',$script,true))."'";
            $scripts .= '<div hidden data-atf-script-effects="'.UI::e(json_encode($view['scriptEffects'], JSON_THROW_ON_ERROR)).'"></div>'
                .'<pre aria-live="polite" data-atf-script-console data-atf-script-execution-error="'
                .StudioText::label('script_effect_error').'"></pre><script>'.$script.'</script>';
        }
        $policy = $hashes !== '' ? '; script-src '.trim($hashes) : '';
        if (empty($managed['channel'])) $result['issues'][] = StudioText::raw('forum_preview_channel_unavailable');
        $dialog = '';
        if ($animations || !empty($result['forumEffects'])) {
            $dialog .= '<button type="button" data-atf-preview-play-effects>'.StudioText::label('policy_play').'</button>'
                .'<button type="button" data-atf-preview-pause-effects aria-pressed="false">'.StudioText::label('animation_pause').'</button>'
                .'<button type="button" data-atf-preview-stop-effects>'.StudioText::label('policy_stop').'</button>'
                .'<button type="button" data-atf-preview-play-effects>'.StudioText::label('animation_replay').'</button>'
                .'<output data-atf-preview-effect-status aria-live="polite" data-playing="'.StudioText::label('effect_playing')
                .'" data-idle="'.StudioText::label('effect_idle').'" data-paused="'.StudioText::label('animation_paused').'" data-reduced="'.StudioText::label('effect_reduced').'"></output>';
        }
        if ($component) {
            $state = in_array('loading',$selection['contract']['states'],true) ? 'loading' : 'default';
            $dialog .= '<button type="button" data-atf-preview-open-dialog>'.UI::e($lang->atf_visual_open_modal).'</button>'
                .'<dialog data-atf-preview-dialog aria-label="'.UI::e($lang->atf_visual_open_modal).'">'
                .'<button type="button" autofocus data-atf-preview-close-dialog>'.UI::e($lang->atf_visual_close_modal).'</button>'
                .ForumPreview::inert(VisualContract::preview($id,$values['variants'],$values['sizes'],$state,'document','',
                    $decoration ?? null)).'</dialog>'
                .'<output aria-live="polite" data-atf-preview-diagnostics></output><output data-atf-preview-count></output>';
        }
        if (StudioV1::allowed('security')) {
            $dialog .= '<button type="button" data-atf-preview-metrics>'.StudioText::label('diag_metrics').'</button>'
                .'<output aria-live="polite" data-atf-preview-metrics-output></output>';
        }
        $bindings = [];
        $bindingProperties = ['text'=>'color','surface'=>'background-color','border'=>'border-top-color',
            'radius'=>'border-top-left-radius','padding'=>'padding-top','gap'=>'gap','font-size'=>'font-size','height'=>'height'];
        foreach ($contracts as $entry) {
            $contract = $entry['contract'];
            foreach (array_intersect_key($contract['tokens'] ?? [],$bindingProperties) as $role=>$token) {
                if (isset($result['tokens']['values'][$token])) {
                    $bindings[$contract['id']][$bindingProperties[$role]] = [
                        'token'=>$token,
                        'value'=>\ATF\Tokens\Resolver::display($result['tokens']['values'][$token]),
                        'origin'=>$result['tokens']['provenance'][$token] ?? '',
                    ];
                }
            }
        }
        $editableComponents = [];
        foreach ($contracts as $key=>$entry) {
            if ($entry['active']) {
                $editableComponents[$key] = ['label'=>ComponentEditor::name($key,$entry['contract']),
                    'editable'=>$entry['contract']['criticality'] === 'presentation'];
            }
        }
        $document = '<!doctype html><html data-atf-build-family="'.UI::e($slug).'" data-atf-visual-family="'.UI::e($family).'"'
            .($result['background'] ? ' data-atf-style-background="preview"' : '').' data-atf-motion="'.UI::e($values['motion']).'"><head><meta charset="utf-8">'
            .'<meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; base-uri &apos;none&apos;; '
            .'form-action &apos;none&apos;; img-src data:; font-src data:; style-src &apos;unsafe-inline&apos;'.UI::e($policy).'">'
            .'<style>'.$css.'</style><style id="atf-preview-tokens">'.$tokenCss.'</style>'.$customStyles.'</head><body class="atf-active '
            .UI::e($result['classes']).'" data-atf-page-settings="1" data-atf-forum-preview data-atf-preview-components="'
            .htmlspecialchars(json_encode($editableComponents, JSON_THROW_ON_ERROR), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            .'" data-atf-color-bindings="'
            .UI::e(json_encode($bindings, JSON_THROW_ON_ERROR)).'">'.$result['html'].$dialog.$scripts.'</body></html>';
        return ['document'=>$document,'channel'=>$managed['channel'] ?? '','width'=>$selection['viewport'],
            'framedComponent'=>$component && $role !== 'none' ? $id : '', 'issues'=>array_values(array_unique([...$result['issues'],...$warnings])),'faults'=>$faults,
            'tokenView'=>$view ? ['tokens'=>$result['tokens'],'familyTokens'=>$view['tokens']['values']] : null];
    }
}
