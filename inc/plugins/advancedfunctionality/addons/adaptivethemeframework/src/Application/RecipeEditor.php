<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Components\Recipe;
use ATF\Frames\Geometry;
use ATF\Frames\Renderer;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }
require_once dirname(__DIR__).'/Frames/Renderer.php';

require_once __DIR__.'/StudioText.php';

final class RecipeEditor
{
    public static function input(object $request): array
    {
        $data = [];
        foreach (['frameRole','family','recipe','mode','base','highlight','shadow','trigger','easing','direction','pieces','geometry'] as $key) {
            $data[$key] = $request->get_input($key);
        }
        if (strlen($data['pieces']) + strlen($data['geometry']) > 131072) throw new \DomainException('atf.frame_limit');
        foreach (['width','height','duration','delay','intensity','iterations'] as $key) {
            $data[$key] = $request->get_input($key, \MyBB::INPUT_INT);
        }
        foreach (['insets','overflow'] as $field) {
            foreach (['top','right','bottom','left'] as $side) {
                $value = $request->get_input($field.'_'.$side);
                if (!preg_match('/^\d+(?:\.\d+)?$/D', $value)) throw new \DomainException('atf.frame_bounds');
                $data[$field][] = (float)$value;
            }
        }
        $data['remove'] = $request->get_input('remove') === '1';
        return $data;
    }

    private static function inspect(string $role, object $frame, ?object $material, ?object $effect, int $width): void
    {
        $t = [StudioText::class, 'label'];
        $size = ($frame->passport->version ?? 1) === 2 && $width > 0 ? [$width,$frame->height] : null;
        $body = Renderer::frame($role,$frame,'<button type="button">'.$t('recipe_content').'</button>',
            $material,$effect,$size,true);
        $sprite = Geometry::sprite($frame->family)['markup'];
        $actual = $size[0] ?? $frame->width;
        echo '<details data-geometry><summary>'.$t('recipe_geometry').' '.(int)$actual.' × '.(int)$frame->height.'</summary>
            <p>'.$t('recipe_geometry_help').'</p>';
        foreach ([1,1.25,1.5,2,4] as $scale) {
            echo '<button type="button" data-scale="'.$scale.'">'.($scale*100).'%</button>';
        }
        $html = '<!doctype html><meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; style-src &apos;unsafe-inline&apos;">'
            .'<body class="atf-active" style="zoom:1">'.$sprite.$body.'</body>';
        echo '<iframe sandbox="" title="'.$t('recipe_frame_geometry').'" width="100%" height="350" loading="lazy" srcdoc="'
            .htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"></iframe></details>';
    }

    public static function render(object $config, string $form, string $hidden, int $width = 0): void
    {
        $t = [StudioText::class, 'label'];
        $families = array_keys(af_atf_previewable_visual_families());
        foreach (array_merge([''], array_keys((array)$config->frames)) as $role) {
            $frame = $config->frames->$role ?? null;
            $name = $frame->recipe ?? '';
            $material = $config->materials->$name ?? null;
            $effect = $config->animations->$name ?? null;
            echo $form.'>'.$hidden.'<input type="hidden" name="editorRole" value="'.UI::e($role).'"><details><summary>'.$t('recipe_frame').' · '.UI::e($role ?: $t('recipe_new_role')).'</summary>
                <label>'.$t('recipe_name').' <input name="recipe" required pattern="[a-z][a-z0-9-]{0,47}" value="'.UI::e($name).'"></label>';
            foreach (['frameRole'=>[$role ? [$role] : Geometry::ROLES,$role],
                'family'=>[$families,$frame->family ?? ''], 'mode'=>[Recipe::MODES,$material->mode ?? ''],
                'trigger'=>[Recipe::TRIGGERS,$effect->trigger ?? ''], 'easing'=>[Recipe::EASING,$effect->easing ?? ''],
                'direction'=>[['normal','reverse','alternate'],$effect->direction ?? '']] as $key=>[$values,$active]) {
                echo '<label>'.$t('recipe_'.$key).' <select name="'.$key.'">';
                foreach ($values as $value) echo '<option'.($active === $value ? ' selected' : '').'>'.UI::e($value).'</option>';
                echo '</select></label> ';
            }
            foreach (['base'=>'#293545','highlight'=>'#8fb7ff','shadow'=>'#101d2d'] as $key=>$color) {
                echo '<label>'.$t('recipe_'.$key).' <input type="color" name="'.$key.'" value="'.UI::e($material->$key ?? $color).'"></label>';
            }
            foreach (['width'=>[$frame->width ?? 320,1,32768],'height'=>[$frame->height ?? 160,1,32768],
                'duration'=>[$effect->duration ?? 1800,200,10000],'delay'=>[$effect->delay ?? 0,0,5000],
                'iterations'=>[$effect->iterations ?? 1,1,10],'intensity'=>[$effect->intensity ?? 0,0,100]] as $key=>[$value,$min,$max]) {
                echo '<label>'.$t('recipe_'.$key).' <input type="number" required name="'.$key.'" min="'.$min.'" max="'.$max.'" value="'.(int)$value.'"></label>';
            }
            echo '<fieldset data-motion><legend>'.$t('recipe_glow').'</legend>
                <button type="button" data-play>'.$t('recipe_preview').'</button>
                <button type="button" data-stop>'.$t('recipe_stop').'</button>
                <button type="button" data-sample aria-label="'.$t('recipe_sample').'"><span aria-hidden="true">◆ ◆ ◆</span></button>
                <output aria-live="polite"></output></fieldset>';
            foreach (['insets'=>'safeInsets','overflow'=>'overflow'] as $field=>$key) {
                echo '<fieldset><legend>'.$t('recipe_'.$key).' · px</legend>';
                foreach (['top','right','bottom','left'] as $i=>$side) {
                    $value = (float)($frame->passport->$key[$i] ?? 0);
                    echo '<label>'.$t('recipe_'.$side).' <input type="number" required min="0" max="32768" step="any" name="'.$field.'_'.$side.'" value="'.$value.'"></label>';
                }
                echo '</fieldset>';
            }
            if ($frame && StudioV1::allowed('preview')) {
                try {
                    self::inspect($role,$frame,$material,$effect,$width);
                } catch (\DomainException $error) {
                    echo '<p role="alert">'.$t('recipe_check').' · '.UI::e(Renderer::diagnostic($error->getMessage())).'</p>';
                }
            }
            $pieces = $frame->passport->pieces ?? [];
            $settings = array_intersect_key((array)($frame->passport ?? null), array_flip(['version','minSize','maxSize','responsive']));
            echo '<label>'.$t('recipe_passport').'
                <textarea rows="4" cols="65" name="geometry">'.UI::e($settings
                    ? json_encode((object)$settings, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) : '').'</textarea></label>';
            $parts = Geometry::resources($frame->family ?? ($families[0] ?? 'gothic'));
            echo '<details><summary>'.$t('recipe_parts').'</summary><ul>';
            foreach ($parts as $part=>$info) {
                echo '<li>'.UI::e($part.' · '.$info['kind'].' · '.implode(' ', $info['viewBox'])
                    .' · '.implode(', ', $info['modes'])).'</li>';
            }
            echo '</ul></details>';
            echo '<label>'.$t('recipe_json').' <textarea rows="5" cols="65" name="pieces">'
                .UI::e(json_encode($pieces, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)).'</textarea></label>';
            if ($frame) echo '<label><input type="checkbox" name="remove" value="1"> '.$t('recipe_inherit').'</label>';
            echo '<button name="studio_action" value="families.recipe">'.$t('recipe_save').'</button></details></form>';
        }
    }
}
