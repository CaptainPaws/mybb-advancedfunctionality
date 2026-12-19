<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Components\VisualContract;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Components/VisualContract.php';

final class Playground
{
    public static function render(object $request, int $snapshot): void
    {
        $catalog = array_filter(VisualContract::catalog(), static fn(array $entry): bool => $entry['active']);
        if (!$catalog) {
            echo '<p>Нет активных компонентов с визуальным контрактом.</p>';
            return;
        }
        $id = $request->get_input('component');
        if (!isset($catalog[$id])) $id = array_key_first($catalog);
        $contract = $catalog[$id]['contract'];
        echo '<form method="get" class="af-acp-panel"><fieldset><legend>Предпросмотр компонента</legend>
            <input type="hidden" name="module" value="advancedfunctionality">
            <input type="hidden" name="af_view" value="adaptivethemeframework">
            <input type="hidden" name="atf_tab" value="studio">
            <input type="hidden" name="snapshot" value="'.$snapshot.'">';
        $choices = ['component'=>array_keys($catalog), 'variants'=>$contract['variants'],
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
        $document = '<!doctype html><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'">'
            .'<style>'.$css.'</style>'.$html;
        echo '<iframe sandbox="" title="Компонент ATF" width="'.$values['width'].'" srcdoc="'.UI::e($document).'"></iframe>';
    }
}
