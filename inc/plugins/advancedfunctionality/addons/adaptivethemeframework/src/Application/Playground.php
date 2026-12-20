<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Components\VisualContract;
use ATF\Tokens\Styles;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Components/VisualContract.php';

final class Playground
{
    public static function render(object $request, int $snapshot, ?array $view): void
    {
        global $lang;
        \AF_Admin_Adaptivethemeframework::asset('studio-workspace.js');
        $catalog = array_filter(VisualContract::catalog(), static fn(array $entry): bool => $entry['active'] && $entry['preview']);
        if (!$catalog) {
            echo '<p>Нет активных компонентов с визуальным контрактом.</p>';
            return;
        }
        $id = $request->get_input('component');
        if (!isset($catalog[$id])) $id = isset($catalog['atf.studio.card']) ? 'atf.studio.card' : array_key_first($catalog);
        $contract = $catalog[$id]['contract'];
        echo '<form method="get" class="af-acp-panel" data-atf-playground="'
            .UI::e(\AF_Admin_Adaptivethemeframework::url('studio_v1', ['studio_action'=>'component.fragment'])).'"><fieldset><legend>Предпросмотр компонента</legend>
            <input type="hidden" name="module" value="advancedfunctionality">
            <input type="hidden" name="af_view" value="adaptivethemeframework">
            <input type="hidden" name="atf_tab" value="studio">
            <input type="hidden" name="snapshot" value="'.$snapshot.'">';
        $choices = ['scenario'=>['component','profile','profile-long'], 'component'=>array_keys($catalog), 'variants'=>$contract['variants'],
            'sizes'=>$contract['sizes'], 'states'=>$contract['states'], 'width'=>['320','390','834','1440']];
        $values = [];
        foreach ($choices as $name=>$options) {
            $input = $request->get_input($name);
            $values[$name] = in_array($input, $options, true) ? $input : $options[0];
            echo '<label>'.$name.' <select name="'.$name.'">';
            foreach ($options as $option) {
                echo '<option'.($values[$name] === $option ? ' selected' : '').'>'.UI::e($option).'</option>';
            }
            echo '</select></label> ';
        }
        echo '<button>Показать</button> ';
        if ($values['scenario'] === 'component') {
            echo '<button type="button" data-atf-load-fragment>'.UI::e($lang->atf_studio_component_fragment).'</button>'
                .'<output aria-live="polite" data-atf-fragment-status data-error="'.UI::e($lang->atf_studio_load_error).'"></output>';
        }
        echo '</fieldset></form>';
        $css = file_get_contents(dirname(__DIR__, 2).'/assets/studio-visual.css');
        if ($values['scenario'] !== 'component') {
            $long = $values['scenario'] === 'profile-long';
            $text = $long ? str_repeat('Название раздела ', 25) : 'Архив';
            $html = '<div data-atf-token-scope="personal">'.af_adaptivethemeframework_render_profile_main(['native'=>[
                'profilefields'=>'<tr><td>Раздел</td><td>'.$text.'</td></tr><tr><td>Статус</td><td>Участник</td></tr>',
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
        $css .= 'body.atf-active{background:var(--atf-color-surface);color:var(--atf-color-text);overflow-wrap:anywhere;'
            .'font-size:var(--atf-font-size-md,1rem);line-height:var(--atf-line-height,1.5)}';
        $css .= VisualContract::tokenCss($catalog, 'body.atf-active');
        $document = '<!doctype html><html data-atf-build-family="'.UI::e($family).'"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'">'
            .'<style>'.$css.'</style><style id="atf-preview-tokens">'.$tokenCss.'</style><body class="atf-active"><!-- atf-fragment-start -->'.$html.'<!-- atf-fragment-end --></body>';
        echo '<iframe data-atf-token-preview sandbox="" title="Компонент ATF" width="'.$values['width'].'" srcdoc="'.UI::e($document).'"></iframe>';
    }
}
