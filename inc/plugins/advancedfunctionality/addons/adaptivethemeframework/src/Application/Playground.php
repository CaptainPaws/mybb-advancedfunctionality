<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Components\VisualContract;
use ATF\Tokens\Styles;
use ATF\Frames\Geometry;
use ATF\Frames\Renderer;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Components/VisualContract.php';

require_once __DIR__.'/StudioText.php';

final class Playground
{
    public static function render(object $request, int $snapshot, ?array $view): void
    {
        global $lang;
        \AF_Admin_Adaptivethemeframework::asset('studio-workspace.js');
        $catalog = array_filter(VisualContract::catalog(), static fn(array $entry): bool => $entry['active'] && $entry['preview']);
        if (!$catalog) {
            echo '<p>'.UI::e($lang->atf_visual_no_components).'</p>';
            return;
        }
        $id = $request->get_input('component');
        if (!isset($catalog[$id])) $id = isset($catalog['atf.studio.card']) ? 'atf.studio.card' : array_key_first($catalog);
        $contract = $catalog[$id]['contract'];
        echo '<form method="get" class="af-acp-panel" data-atf-playground="'
            .UI::e(\AF_Admin_Adaptivethemeframework::url('studio_v1', ['studio_action'=>'component.fragment'])).'"><fieldset><legend>'.UI::e($lang->atf_visual_playground).'</legend>
            <input type="hidden" name="module" value="advancedfunctionality">
            <input type="hidden" name="af_view" value="adaptivethemeframework">
            <input type="hidden" name="atf_tab" value="studio">
            <input type="hidden" name="snapshot" value="'.$snapshot.'">';
        $choices = ['scenario'=>['component','profile','profile-long'], 'component'=>array_keys($catalog), 'variants'=>$contract['variants'],
            'sizes'=>$contract['sizes'], 'states'=>$contract['states'], 'width'=>['320','390','834','1440'],
            'frameFamily'=>array_merge(['none'], array_keys(af_atf_previewable_visual_families()))];
        $values = [];
        foreach ($choices as $name=>$options) {
            $input = $request->get_input($name);
            $values[$name] = in_array($input, $options, true) ? $input : $options[0];
            $key = 'atf_visual_field_'.$name;
            echo '<label>'.UI::e((string)$lang->{$key}).' <select name="'.$name.'">';
            foreach ($options as $option) {
                $label = $option;
                if ($name === 'scenario') {
                    $scenario = 'atf_visual_scenario_'.str_replace('-', '_', $option);
                    $label = (string)$lang->{$scenario};
                } elseif ($name === 'frameFamily') {
                    $label = $option === 'none' ? $lang->atf_visual_scenario_none : af_atf_visual_family_label($option);
                }
                echo '<option value="'.UI::e($option).'"'.($values[$name] === $option ? ' selected' : '').'>'.UI::e($label).'</option>';
            }
            echo '</select></label> ';
        }
        $requestedHeight = max(0, min(32768, $request->get_input('frameHeight', \MyBB::INPUT_INT)));
        echo '<label>'.UI::e($lang->atf_visual_frame_height).' <input type="number" min="1" max="32768" name="frameHeight" value="'
            .($requestedHeight ?: '').'"></label> <button>'.UI::e($lang->atf_visual_show).'</button> ';
        if ($values['scenario'] === 'component') {
            echo '<button type="button" data-atf-load-fragment>'.UI::e($lang->atf_studio_component_fragment).'</button>'
                .'<output aria-live="polite" data-atf-fragment-status data-error="'.UI::e($lang->atf_studio_load_error).'"></output>';
        }
        echo '</fieldset></form>';
        $css = file_get_contents(dirname(__DIR__, 2).'/assets/studio-visual.css');
        if ($values['scenario'] !== 'component') {
            $long = $values['scenario'] === 'profile-long';
            $text = $long ? str_repeat($lang->atf_studio_component_input.' ', 25) : $lang->atf_visual_profile_archive;
            $html = '<div data-atf-token-scope="personal">'.af_adaptivethemeframework_render_profile_main(['native'=>[
                'profilefields'=>'<tr><td>'.UI::e($lang->atf_visual_profile_section).'</td><td>'.UI::e($text).'</td></tr><tr><td>'
                    .UI::e($lang->atf_visual_profile_status).'</td><td>'.UI::e($lang->atf_visual_profile_member).'</td></tr>',
                'signature'=>'',
            ]]).'</div>';
            $css .= file_get_contents(dirname(__DIR__, 2).'/assets/adaptivethemeframework.css');
        } else {
            $html = VisualContract::preview($id, $values['variants'], $values['sizes'], $values['states']);
        }
        $family = '';
        if ($view && $values['scenario'] === 'component') {
            require_once dirname(__DIR__).'/Components/Layout.php';
            $config = $view['resolved'];
            $family = $config->id;
            foreach (array_keys($catalog) as $component) {
                if (isset($config->components->$component->layout)) {
                    $css .= \ATF\Components\Layout::css($family, $component, $config->components->$component->layout, $catalog);
                }
                if (isset($config->templates->$component->slots)) {
                    $css .= \ATF\Components\Layout::slots($component, $config->templates->$component->slots, $catalog);
                }
            }
        }
        require_once dirname(__DIR__).'/Tokens/Styles.php';
        $tokenCss = $view ? Styles::rules('body.atf-active', $view['tokens']) : '';
        $css .= 'body.atf-active{margin:0;background:var(--atf-color-surface);color:var(--atf-color-text);overflow-wrap:anywhere;'
            .'font-size:var(--atf-font-size-md,1rem);line-height:var(--atf-line-height,1.5)}';
        $css .= VisualContract::tokenCss($catalog, 'body.atf-active');
        $frameRole = $values['scenario'] === 'component' ? ($contract['frameRole'] ?? ($contract['role'] === 'card' ? 'card' : 'none')) : 'none';
        $visualFamily = $values['frameFamily'];
        $sprite = '';
        $actualWidth = (int)$values['width'];
        $html = '<!-- atf-fragment-start --><div data-atf-preview-fragment>'.$html.'</div><!-- atf-fragment-end -->';
        $adaptive = false;
        if ($frameRole !== 'none') {
            require_once dirname(__DIR__).'/Frames/Renderer.php';
            $frame = $view['resolved']->frames->$frameRole ?? null;
            require_once __DIR__.'/Recovery.php';
            $provider = static function (string $family) use ($frameRole, $html): ?array {
                if ($family === 'none') return null;
                return ['html'=>Renderer::preset($frameRole,$family,$html), 'family'=>$family,
                    'css'=>Renderer::presetCss($family), 'sprite'=>Geometry::sprite($family)['markup']];
            };
            $result = Recovery::resolve('resource', [
                'requested'=>static function () use ($request,$frame,$provider,$visualFamily,$actualWidth,
                    $frameRole,$html,$view,$requestedHeight): ?array {
                    if (!$frame) return $visualFamily === 'none' ? ['html'=>$html,'family'=>'none'] : $provider($visualFamily);
                    $adaptive = ($frame->passport->version ?? 1) === 2;
                    $width = $request->get_input('frameWidth', \MyBB::INPUT_INT);
                    $width = $adaptive && $width >= 1 && $width <= $actualWidth ? $width : $actualWidth;
                    $name = $frame->recipe ?? '';
                    return ['html'=>Renderer::frame($frameRole,$frame,$html,$view['resolved']->materials->$name ?? null,
                        $view['resolved']->animations->$name ?? null, $adaptive ? [$width,$requestedHeight ?: $frame->height] : null),
                        'family'=>$frame->family, 'sprite'=>Geometry::sprite($frame->family)['markup'],
                        'adaptive'=>$adaptive, 'width'=>$width];
                },
                'compatible'=>static fn() => $provider($visualFamily),
                'base'=>static fn() => ['html'=>$html,'family'=>'none'],
            ]);
            $fallback = $result['value'] ?? [];
            $html = $fallback['html'] ?? $html;
            $visualFamily = $fallback['family'] ?? 'none';
            $sprite = $fallback['sprite'] ?? '';
            $css .= $fallback['css'] ?? '';
            $adaptive = $fallback['adaptive'] ?? false;
            $actualWidth = $fallback['width'] ?? $actualWidth;
            if ($result['diagnosticId'] !== null) {
                echo '<p role="alert">'.StudioText::label('diag_frame_fallback').' '.UI::e($result['diagnosticId']).'</p>';
            }
        }
        if (isset($view['resolved']->defaults->fonts) && is_object($view['resolved']->defaults->fonts)) {
            require_once dirname(__DIR__).'/Assets/EditorFonts.php';
            $roles = $contract['type'] === 'primitive' && $values['scenario'] === 'component' ? ['body'] : ['body','heading'];
            $faces = \ATF\Assets\EditorFonts::previewCss($view['resolved']->defaults->fonts, $roles);
            $css .= $faces['css'];
            if ($faces['missing']) echo '<p>'.UI::e($lang->atf_visual_font_fallback).'</p>';
        }

        require_once dirname(__DIR__).'/Runtime/VisualAssets.php';
        $managed = \ATF\Runtime\VisualAssets::preview($visualFamily);
        $policy = empty($managed) ? '' : '; script-src '.$managed['csp'];
        $dialog = '';
        if ($managed && $values['scenario'] === 'component') {
            $demoState = in_array('loading',$contract['states'],true) ? 'loading' : 'default';
            $dialog = '<button type="button" data-atf-preview-open-dialog>'.UI::e($lang->atf_visual_open_modal).'</button>'
                .'<dialog data-atf-preview-dialog aria-label="'.UI::e($lang->atf_visual_open_modal).'">'
                .'<button type="button" autofocus data-atf-preview-close-dialog>'.UI::e($lang->atf_visual_close_modal).'</button>'
                .VisualContract::preview($id,$values['variants'],$values['sizes'],$demoState).'</dialog>'
                .'<output aria-live="polite" data-atf-preview-diagnostics></output>'
                .'<output data-atf-preview-count></output>';
        }
        if ($managed && StudioV1::allowed('security')) {
            $dialog .= '<button type="button" data-atf-preview-metrics>'.StudioText::label('diag_metrics').'</button>'
                .'<output aria-live="polite" data-atf-preview-metrics-output></output>';
        }

        $document = '<!doctype html><html data-atf-build-family="'.UI::e($family).'" data-atf-visual-family="'.UI::e($visualFamily)
            .'"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data:; font-src data:; style-src \'unsafe-inline\''.UI::e($policy).'">'
            .'<style>'.$css.'</style><style id="atf-preview-tokens">'.$tokenCss.'</style><body class="atf-active">'.$sprite.$html
            .$dialog.($managed['source'] ?? '').'</body>';
        echo '<iframe data-atf-token-preview'.(!empty($managed['channel']) ? ' data-atf-preview-channel="'.$managed['channel'].'"' : '')
            .($adaptive ? ' data-atf-adaptive-frame="'.$actualWidth.'"' : '')
            .($frameRole !== 'none' ? ' data-atf-framed-component="'.UI::e($id).'"' : '')
            .' sandbox="'.($managed ? 'allow-scripts' : '').'" style="max-width:100%" title="'.UI::e($lang->atf_visual_playground).'" width="'.$values['width']
            .'" srcdoc="'.UI::e($document).'"></iframe>';
    }
}
