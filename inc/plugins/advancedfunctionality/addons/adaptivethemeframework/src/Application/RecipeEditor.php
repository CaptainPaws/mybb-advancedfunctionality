<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Components\Recipe;
use ATF\Frames\Geometry;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Components/Recipe.php';

final class RecipeEditor
{
    public static function input(object $request): array
    {
        $data = [];
        foreach (['frameRole','family','recipe','mode','base','highlight','shadow','trigger','easing','direction','pieces'] as $key) {
            $data[$key] = $request->get_input($key);
        }
        if (strlen($data['pieces']) > 65536) throw new \DomainException('atf.frame_limit');
        foreach (['width','height','duration','delay','intensity','iterations'] as $key) {
            $data[$key] = $request->get_input($key, \MyBB::INPUT_INT);
        }
        foreach (['insets','overflow'] as $field) {
            foreach (['top','right','bottom','left'] as $side) {
                $data[$field][] = $request->get_input($field.'_'.$side, \MyBB::INPUT_INT);
            }
        }
        $data['remove'] = $request->get_input('remove') === '1';
        return $data;
    }

    public static function render(object $config, string $form, string $hidden): void
    {
        $families = array_keys(af_atf_ready_visual_families());
        foreach (array_merge([''], array_keys((array)$config->frames)) as $role) {
            $frame = $config->frames->$role ?? null;
            $name = $frame->recipe ?? '';
            $material = $config->materials->$name ?? null;
            $effect = $config->animations->$name ?? null;
            echo $form.'>'.$hidden.'<details><summary>Рамка и материал · '.UI::e($role ?: 'Новая роль').'</summary>
                <label>Рецепт <input name="recipe" required pattern="[a-z][a-z0-9-]{0,47}" value="'.UI::e($name).'"></label>';
            foreach (['frameRole'=>[$role ? [$role] : Geometry::ROLES,$role],
                'family'=>[$families,$frame->family ?? ''], 'mode'=>[Recipe::MODES,$material->mode ?? ''],
                'trigger'=>[Recipe::TRIGGERS,$effect->trigger ?? ''], 'easing'=>[Recipe::EASING,$effect->easing ?? ''],
                'direction'=>[['normal','reverse','alternate'],$effect->direction ?? '']] as $key=>[$values,$active]) {
                echo '<label>'.$key.' <select name="'.$key.'">';
                foreach ($values as $value) echo '<option'.($active === $value ? ' selected' : '').'>'.UI::e($value).'</option>';
                echo '</select></label> ';
            }
            foreach (['base'=>'#293545','highlight'=>'#8fb7ff','shadow'=>'#101d2d'] as $key=>$color) {
                echo '<label>'.$key.' <input type="color" name="'.$key.'" value="'.UI::e($material->$key ?? $color).'"></label>';
            }
            foreach (['width'=>[$frame->width ?? 320,1,32768],'height'=>[$frame->height ?? 160,1,32768],
                'duration'=>[$effect->duration ?? 1800,200,10000],'delay'=>[$effect->delay ?? 0,0,5000],
                'iterations'=>[$effect->iterations ?? 1,1,10],'intensity'=>[$effect->intensity ?? 0,0,100]] as $key=>[$value,$min,$max]) {
                echo '<label>'.$key.' <input type="number" required name="'.$key.'" min="'.$min.'" max="'.$max.'" value="'.(int)$value.'"></label>';
            }
            echo '<fieldset data-motion><legend>Пульсация свечения</legend>
                <button type="button" data-play>Предпросмотр</button>
                <button type="button" data-stop>Остановить</button>
                <button type="button" data-sample aria-label="Образец эффекта"><span aria-hidden="true">◆ ◆ ◆</span></button>
                <output aria-live="polite"></output></fieldset>';
            foreach (['insets'=>'safeInsets','overflow'=>'overflow'] as $field=>$key) {
                echo '<fieldset><legend>'.$key.' · px</legend>';
                foreach (['top','right','bottom','left'] as $i=>$side) {
                    $value = (int)($frame->passport->$key[$i] ?? 0);
                    echo '<label>'.$side.' <input type="number" required min="0" max="32768" name="'.$field.'_'.$side.'" value="'.$value.'"></label>';
                }
                echo '</fieldset>';
            }
            $pieces = $frame->passport->pieces ?? [];
            foreach ($pieces as $piece) unset($piece->material);
            echo '<label>Детали рамки · JSON <textarea rows="5" cols="65" name="pieces">'
                .UI::e(json_encode($pieces, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)).'</textarea></label>';
            if ($frame) echo '<label><input type="checkbox" name="remove" value="1"> Вернуть наследование рамки</label>';
            echo '<button name="studio_action" value="families.recipe">Сохранить рецепт</button></details></form>';
        }
    }
}
