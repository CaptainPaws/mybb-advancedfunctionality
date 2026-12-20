<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Components\VisualContract;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Components/VisualContract.php';

final class Playground
{
    public static function render(object $request, int $snapshot, ?array $view): void
    {
        $catalog = array_filter(VisualContract::catalog(), static fn(array $entry): bool => $entry['active']);
        if (!$catalog) {
            echo '<p>Нет активных компонентов с визуальным контрактом.</p>';
            return;
        }
        $id = $request->get_input('component');
        if (!isset($catalog[$id])) $id = isset($catalog['atf.studio.card']) ? 'atf.studio.card' : array_key_first($catalog);
        $contract = $catalog[$id]['contract'];
        echo '<form method="get" class="af-acp-panel"><fieldset><legend>Предпросмотр компонента</legend>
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
        echo '<button>Показать</button></fieldset></form>';
        $html = VisualContract::preview($id, $values['variants'], $values['sizes'], $values['states']);
        $css = file_get_contents(dirname(__DIR__, 2).'/assets/studio-visual.css');
        if ($values['scenario'] !== 'component') {
            $long = $values['scenario'] === 'profile-long';
            $text = $long ? str_repeat('Название раздела ', 25) : 'Архив';
            $html = af_adaptivethemeframework_render_profile_main(['native'=>[
                'profilefields'=>'<tr><td>Раздел</td><td>'.$text.'</td></tr><tr><td>Статус</td><td>Участник</td></tr>',
                'signature'=>'',
            ]]);
            $css .= file_get_contents(dirname(__DIR__, 2).'/assets/adaptivethemeframework.css');
        }
        $variables = [];
        $family = '';
        if ($view && $values['scenario'] === 'component') {
            require_once dirname(__DIR__).'/Components/Layout.php';
            $config = $view['resolved'];
            $family = $config->id;
            if (isset($config->components->$id->layout)) {
                $css .= \ATF\Components\Layout::css($family, $id, $config->components->$id->layout, $catalog);
            }
            if (isset($config->templates->$id->slots)) {
                $css .= \ATF\Components\Layout::slots($id, $config->templates->$id->slots, $catalog);
            }
        }
        if ($view) {
            foreach (\ATF\Tokens\Resolver::core() as $key=>$rule) {
                $variables[$key] = $rule['css'];
                $css .= 'body.atf-active{'.$rule['css'].':'.$view['tokens']['values'][$key].'}';
            }
        }
        $css .= 'body.atf-active{background:var(--atf-color-surface);color:var(--atf-color-text);overflow-wrap:anywhere}'
            .'[data-atf-component]{background:var(--atf-color-surface-raised);color:var(--atf-color-accent)}';
        $css .= '.atf-card{display:flex;flex-direction:column;gap:8px;padding:12px}'
            .'.atf-card--accent,.atf-button--accent{border:2px solid var(--atf-color-accent)}'
            .'[data-atf-size=compact]{font-size:80%}[data-atf-state~=focus]{outline:2px solid currentColor}'
            .'[data-atf-state~=hover]{text-decoration:underline}[data-atf-state~=active]{font-weight:bold}'
            .'[data-atf-state~=disabled],[data-atf-state~=loading]{opacity:.55}';
        $document = '<!doctype html><html data-atf-build-family="'.UI::e($family).'"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'">'
            .'<style>'.$css.'</style><body class="atf-active">'.$html.'</body>';
        echo '<iframe data-preview-vars="'.UI::e(json_encode($variables, JSON_THROW_ON_ERROR)).'" sandbox="" title="Компонент ATF" width="'.$values['width'].'" srcdoc="'.UI::e($document).'"></iframe>';
    }
}
