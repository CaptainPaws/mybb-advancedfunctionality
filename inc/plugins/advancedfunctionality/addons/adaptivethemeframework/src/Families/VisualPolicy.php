<?php
declare(strict_types=1);

namespace ATF\Families;

use ATF\Assets\HeaderAppearance;
use ATF\Components\Recipe;
use ATF\Components\VisualContract;
use DomainException;
use stdClass;

if (!defined('IN_MYBB')) { die('No direct access'); }

require_once dirname(__DIR__).'/Components/Recipe.php';
require_once dirname(__DIR__).'/Components/VisualContract.php';
require_once dirname(__DIR__).'/Assets/HeaderAppearance.php';

/** Palette, appearance and element semantics keep their original owners. */
final class VisualPolicy
{
    public const EFFECTS = ['reveal','fade-out','lift','slide','scale','pulse','glow','shine','tint','border','ornament','sway','twinkle','transition'];
    public const TRIGGERS = ['hover','focus','visible','state','loop'];
    public const MOTION = ['full','moderate','minimal'];
    public const PERSONAL = ['postbit','profile','thread','theme'];
    public const ELEMENT = ['postbit','profile','application','character-sheet'];
    public const ICONS = ['star','chat','file'];
    public const FORUM_NUMBERS = ['titleSize'=>[12,40],'padding'=>[8,40],'gap'=>[4,28],'radius'=>[0,32],
        'minHeight'=>[64,240],'x'=>[0,100],'y'=>[0,100],'scale'=>[100,175],'brightness'=>[40,150],
        'contrast'=>[50,150],'saturation'=>[0,160],'shade'=>[0,100],'tint'=>[0,100],'glow'=>[0,100]];
    public const FORUM_FONTS = ['body'=>'var(--atf-font-body,system-ui)','heading'=>'var(--atf-font-heading,serif)',
        'sans'=>'system-ui,sans-serif','serif'=>'Georgia,serif','mono'=>'ui-monospace,monospace'];
    public const FORUM_FIELDS = ['accent','text','material','frame','background','ornament','font','weight','animation','motion'];
    public const HEADER_MODES = ['desktop','tablet','mobile'];

    public static function apply(stdClass $config,array $input): void
    {
        $target = $input['target'];
        $kind = $input['kind'];
        $entry = $input['values'];
        switch ($kind) {
            case 'animation':
                $map = $config->animations->{'atf.managed'} ??= new stdClass();
                break;
            case 'personal':
                $map = $config->policies->personalAppearance;
                if (!in_array($target,self::PERSONAL,true)) throw new DomainException('atf.policy_target');
                break;
            case 'element':
                $map = $config->policies->elementTheme;
                if (!in_array($target,self::ELEMENT,true)) throw new DomainException('atf.policy_target');
                break;
            case 'forum':
                if (!preg_match('/^(category|forum):[1-9][0-9]{0,9}$/D',$target)
                    || (!$input['reset'] && !isset(self::forumTargets()[$target]))) throw new DomainException('atf.policy_target');
                $map = $config->defaults->forumVisual ??= new stdClass();
                $copy = $input['copy'] ?? '';
                if ($copy !== '') {
                    if ($copy === $target || !isset(self::forumTargets()[$copy]) || empty($input['copyRule'])) {
                        throw new DomainException('atf.policy_target');
                    }
                    $entry = $input['copyRule'];
                }
                if (!empty($input['merge'])) $entry += (array)($map->$target ?? []);
                break;
            case 'header':
                $map = $config->defaults->headerVisual ??= new stdClass();
                if ($target !== 'appearance' && !preg_match('/^(desktop|tablet|mobile):[a-z0-9_-]{1,64}$/D',$target)) {
                    throw new DomainException('atf.policy_target');
                }
                break;
            default:
                throw new DomainException('atf.policy_target');
        }
        if ($input['reset']) unset($map->$target);
        elseif ($kind === 'animation' && !empty($input['disable'])) $map->$target = (object)['disabled'=>true];
        elseif (!$entry) unset($map->$target);
        else $map->$target = (object)$entry;
    }

    public static function validate(stdClass $config,array $catalog,?array $headerRecord = null): array
    {
        $effects = [];
        $rules = (array)($config->animations->{'atf.managed'} ?? []);
        if (count($rules) > 64) throw new DomainException('atf.effect_budget');
        $loops = 0;
        foreach ($rules as $id=>$effect) {
            if (empty($catalog[$id]['active']) || $catalog[$id]['contract']['criticality'] !== 'presentation') {
                throw new DomainException('atf.policy_target');
            }
            if ($effect instanceof stdClass && (array)$effect === ['disabled'=>true]) continue;
            self::effect($effect,$catalog[$id]['contract']['states']);
            if (count($effects) >= 12 || ($effect->trigger === 'loop' && ++$loops > 3)) {
                throw new DomainException('atf.effect_budget');
            }
            $effects[$id] = array_diff_key((array)$effect,['resourceRevisionId'=>true]);
        }
        $personal = (array)$config->policies->personalAppearance;
        foreach ($personal as $surface=>$rule) self::validateSurface($config,'personal',$surface,$rule);
        $element = (array)$config->policies->elementTheme;
        foreach ($element as $surface=>$rule) self::validateSurface($config,'element',$surface,$rule);
        $header = (array)($config->defaults->headerVisual ?? []);
        if ($header) self::validateHeader($config,$header,$headerRecord ?? HeaderAppearance::published());
        $forum = (array)($config->defaults->forumVisual ?? []);
        if (count($forum) > 200) throw new DomainException('atf.config_limit');
        $forumLoops = 0;
        foreach ($forum as $target=>$rule) {
            if (!self::forumKey($target) || !$rule instanceof stdClass
                || array_diff(array_keys((array)$rule),[...self::FORUM_FIELDS,...array_keys(self::FORUM_NUMBERS)])) {
                throw new DomainException('atf.policy_target');
            }
            foreach (['accent','text'] as $field) {
                if (isset($rule->$field) && (!is_string($rule->$field) || !preg_match('/^#[a-f0-9]{6}$/iD',$rule->$field))) {
                    throw new DomainException('atf.invalid_literal');
                }
            }
            foreach (self::FORUM_NUMBERS as $field=>[$min,$max]) {
                if (isset($rule->$field) && (!is_int($rule->$field) || $rule->$field < $min || $rule->$field > $max)) {
                    throw new DomainException('atf.policy_target');
                }
            }
            if ((isset($rule->font) && (!is_string($rule->font) || !isset(self::FORUM_FONTS[$rule->font])))
                || (isset($rule->weight) && !in_array($rule->weight,['400','600','700'],true))
                || (isset($rule->motion) && !in_array($rule->motion,self::MOTION,true))) throw new DomainException('atf.policy_target');
            foreach (['background','ornament'] as $field) {
                if (isset($rule->$field) && $rule->$field !== 'none') self::forumMedia($rule->$field);
            }
            $appearance = clone $rule;
            unset($appearance->ornament);
            if (isset($appearance->frame) && !in_array($appearance->frame,['category','forum','card'],true)) {
                throw new DomainException('atf.frame_role');
            }
            unset($appearance->frame);
            self::appearance($config,$appearance,[]);
            if (isset($rule->animation) && $rule->animation !== 'none') {
                $component = str_starts_with($target,'category:') ? VisualContract::CATEGORY : VisualContract::FORUM_CARD;
                self::effect($rule->animation,$catalog[$component]['contract']['states'] ?? ['default']);
                if ($rule->animation->trigger === 'loop' && ++$forumLoops > 3) throw new DomainException('atf.effect_budget');
            }
        }
        return array_filter(['animations'=>$effects,'header'=>$header,'personal'=>$personal,'element'=>$element,'forum'=>$forum]);
    }

    public static function effect(mixed $effect,?array $states = null): void
    {
        if (!$effect instanceof stdClass || array_diff(array_keys((array)$effect),
            ['type','trigger','duration','delay','iterations','intensity','direction','easing','state','resourceRevisionId'])) {
            throw new DomainException('atf.effect_budget');
        }
        if (isset($effect->resourceRevisionId) && (!is_int($effect->resourceRevisionId) || $effect->resourceRevisionId < 1)) {
            throw new DomainException('atf.build_missing_resource');
        }
        if (!in_array($effect->type ?? null,self::EFFECTS,true) || !in_array($effect->trigger ?? null,self::TRIGGERS,true)
            || !in_array($effect->direction ?? null,['normal','reverse','alternate'],true)
            || !in_array($effect->easing ?? null,Recipe::EASING,true)
            || ($effect->type === 'transition' && $effect->trigger !== 'state')) {
            throw new DomainException('atf.effect_budget');
        }
        $state = $effect->state ?? '';
        if ($effect->trigger === 'state' && (!is_string($state) || !preg_match('/^[a-z][a-z0-9-]{0,31}$/D',$state)
            || ($states !== null && !in_array($state,$states,true)))) throw new DomainException('atf.policy_target');
        $min = $effect->trigger === 'loop' || $effect->type === 'twinkle' ? 800 : 200;
        foreach (['duration'=>[$min,10000],'delay'=>[0,5000],'intensity'=>[0,100],'iterations'=>[1,10]] as $key=>[$from,$to]) {
            if (!is_int($effect->$key ?? null) || $effect->$key < $from || $effect->$key > $to) {
                throw new DomainException('atf.effect_budget');
            }
        }
    }

    public static function fromAsset(array $passport): array
    {
        $effect = $passport['effect'] ?? [];
        $rule = $effect['managed'] ?? (array_intersect_key($effect,Recipe::defaults()) + ['type'=>'glow','state'=>'default']);
        if (!is_array($rule) || isset($rule['resourceRevisionId'])) throw new DomainException('atf.effect_budget');
        self::effect((object)$rule);
        return $rule;
    }

    public static function animationResources(stdClass $config): array
    {
        $ids = [];
        foreach ($config->animations->{'atf.managed'} ?? [] as $rule) {
            if (isset($rule->resourceRevisionId)) $ids[$rule->resourceRevisionId] = $rule->resourceRevisionId;
        }
        foreach ($config->defaults->forumVisual ?? [] as $rule) {
            if (isset($rule->animation->resourceRevisionId)) $ids[$rule->animation->resourceRevisionId] = $rule->animation->resourceRevisionId;
        }
        return array_values($ids);
    }

    private static function validateSurface(stdClass $config,string $kind,string $surface,mixed $rule): void
    {
        $local = in_array($surface,['postbit','profile'],true);
        if (!$rule instanceof stdClass || !in_array($surface,$kind === 'personal' ? self::PERSONAL : self::ELEMENT,true)) {
            throw new DomainException('atf.policy_target');
        }
        $allowed = $kind === 'personal' ? ['mode','accent','frame','material','ornament','overrides','motion']
            : ['accent','icon','chip','ornament','motion','effectBudget',...($local ? [] : ['material','frame'])];
        if (array_diff(array_keys((array)$rule),$allowed)
            || (isset($rule->mode) && !in_array($rule->mode,['adaptive','personal'],true))) {
            throw new DomainException('atf.policy_target');
        }
        if (isset($rule->accent) && (!is_string($rule->accent) || !preg_match('/^#[a-f0-9]{6}$/iD',$rule->accent))) {
            throw new DomainException('atf.invalid_literal');
        }
        if (isset($rule->icon) && !in_array($rule->icon,self::ICONS,true)) throw new DomainException('atf.policy_target');
        if (isset($rule->chip) && !is_bool($rule->chip)) throw new DomainException('atf.policy_target');
        if (isset($rule->motion) && (!in_array($rule->motion,self::MOTION,true)
            || ($kind === 'element' && $local && $rule->motion !== 'minimal'))) throw new DomainException('atf.effect_budget');
        if (isset($rule->effectBudget) && (!is_int($rule->effectBudget) || $rule->effectBudget < 0
            || $rule->effectBudget > ($local ? 0 : 100))) throw new DomainException('atf.effect_budget');
        if (isset($rule->overrides) && (!is_array($rule->overrides)
            || array_diff($rule->overrides,['accent','frame','ornament','background','motion']))) {
            throw new DomainException('atf.policy_target');
        }
        self::appearance($config,$rule,self::frameRoles($kind,$surface));
    }

    public static function forumKey(string $value): bool
    {
        return (bool)preg_match('/^(category|forum):[1-9][0-9]{0,9}$/D',$value);
    }

    private static function forumMedia(mixed $value): void
    {
        if (!$value instanceof stdClass || count((array)$value) !== 1 || !is_int($value->resourceRevisionId ?? null)
            || $value->resourceRevisionId < 1) throw new DomainException('atf.build_missing_resource');
    }

    public static function forumTargets(): array
    {
        global $cache;
        $forums = isset($cache) ? (array)$cache->read('forums') : [];
        $targets = [];
        foreach ($forums as $row) {
            if (!is_array($row) || !in_array($row['type'] ?? '',['c','f'],true) || empty($row['fid'])) continue;
            $kind = $row['type'] === 'c' ? 'category' : 'forum';
            $ancestors = [];
            foreach (explode(',',(string)($row['parentlist'] ?? '')) as $id) {
                $type = $forums[(int)$id]['type'] ?? '';
                if ((int)$id === (int)$row['fid'] || !in_array($type, ['c','f'], true)) continue;
                $ancestors[] = ($type === 'c' ? 'category:' : 'forum:').(int)$id;
            }
            $parts = [];
            foreach (explode(',',(string)($row['parentlist'] ?? '')) as $ancestor) {
                if ((int)$ancestor !== (int)$row['fid'] && isset($forums[(int)$ancestor]['name'])) $parts[] = $forums[(int)$ancestor]['name'];
            }
            $parts[] = (string)$row['name'];
            $targets[$kind.':'.(int)$row['fid']] = ['name'=>(string)$row['name'],'ancestors'=>$ancestors,
                'path'=>implode(' / ',$parts),'description'=>trim(strip_tags((string)($row['description'] ?? '')))];

        }
        return $targets;
    }

    public static function forumRule(array $rules,string $target,array $targets): array
    {
        if (!isset($targets[$target])) return [];
        $effective = [];
        foreach ([...$targets[$target]['ancestors'],$target] as $key) {
            $effective = array_replace($effective,(array)($rules[$key] ?? []));
        }
        return $effective;
    }

    public static function forumAttributes(array $rules,string $target,array $targets): string
    {
        if (!isset($targets[$target])) return '';
        $attrs = '';
        foreach (['accent','text','material','font','weight',...array_keys(self::FORUM_NUMBERS)] as $field) {
            foreach (array_reverse([...$targets[$target]['ancestors'],$target]) as $key) {
                if (!isset(((array)($rules[$key] ?? []))[$field])) continue;
                $attrs .= ' data-atf-forum-'.strtolower($field).'="'.htmlspecialchars_uni($key).'"';
                break;
            }
        }
        return $attrs;
    }

    public static function forumDecor(array $rule,callable $asset): array
    {
        $attrs = '';
        if (isset($rule['motion'])) $attrs .= ' data-atf-personal-motion="'.htmlspecialchars_uni($rule['motion']).'"';
        if (isset($rule['animation'])) {
            $animation = $rule['animation'] === 'none' ? false : array_diff_key((array)$rule['animation'],['resourceRevisionId'=>true]);
            $attrs .= ' data-atf-instance-effect="'.htmlspecialchars_uni(json_encode($animation,JSON_THROW_ON_ERROR)).'"';
        }
        $background = $rule['background'] ?? null;
        if ($background !== null) $attrs .= ' data-atf-forum-background="'.($background === 'none' ? 'none' : 'managed').'"';
        $id = (int)(((array)$background)['resourceRevisionId'] ?? 0);
        $url = $id ? $asset($id) : '';
        $art = $url === '' ? '' : '<div class="atf-forum-card__art atf-forum-managed-art" aria-hidden="true" style="'
            .htmlspecialchars_uni('--atf-forum-image:'.af_atf_background_css_url($url).';').'"></div>';
        $id = (int)(((array)($rule['ornament'] ?? []))['resourceRevisionId'] ?? 0);
        $ornament = $id ? $asset($id) : '';
        if ($ornament !== '') $art .= '<img class="atf-forum-ornament" src="'.htmlspecialchars_uni($ornament).'" alt="" loading="lazy" decoding="async">';
        return [$attrs,$art];
    }

    public static function forumDisplay(string $markup,array $rules,string $target,array $targets,callable $asset,
        callable $frame,bool $preview = false): string
    {
        $rule = self::forumRule($rules,$target,$targets);
        if (!$rule) return $markup;
        [$attrs,$decoration] = self::forumDecor($rule,$asset);
        $attrs .= self::forumAttributes($rules,$target,$targets);
        if (isset($rule['animation'])) $attrs .= VisualContract::nativeAttributes(VisualContract::CATEGORY,$preview);
        if (isset($rule['frame'])) $decoration .= $frame($rule['frame']);
        return preg_replace_callback('~(<header class="atf-forumdisplay__category-header"[^>]*)(>)~',
            static fn($tag)=>$tag[1].' data-atf-forum-style'.$attrs.$tag[2].$decoration,$markup,1) ?? $markup;
    }

    public static function frameRoles(string $kind,string $surface): array
    {
        return $kind === 'element' ? ['card','page'] : match ($surface) {
            'postbit'=>['avatar','card','post'],
            'profile'=>['avatar','card','profile'],
            'thread'=>['avatar','card','thread-banner'],
            default=>[],
        };
    }

    private static function appearance(stdClass $config,stdClass $rule,array $roles): void
    {
        if (isset($rule->frame) && (!is_string($rule->frame) || !in_array($rule->frame,$roles,true)
            || !isset($config->frames->{$rule->frame}))) throw new DomainException('atf.frame_role');
        if (isset($rule->material)) {
            $id = $rule->material;
            if (!is_string($id) || !isset($config->materials->$id,$config->animations->$id)) {
                throw new DomainException('atf.material_missing');
            }
            Recipe::validate($id,$config->materials->$id,$config->animations->$id);
        }
        foreach (['ornament','image'] as $field) {
            if (isset($rule->$field) && (!$rule->$field instanceof stdClass || count((array)$rule->$field) !== 1
                || !is_int($rule->$field->resourceRevisionId ?? null) || $rule->$field->resourceRevisionId < 1)) {
                throw new DomainException('atf.build_missing_resource');
            }
        }
    }

    private static function validateHeader(stdClass $config,array $rules,array $record): void
    {
        if (($record['source'] ?? '') !== 'current') throw new DomainException('atf.invalid_header_snapshot');
        require_once AF_ADDONS.'fastnews/header-composition.php';
        $blocks = $record['data']['header']['panel']['blocks'] ?? [];
        foreach ($rules as $key=>$rule) {
            if (!$rule instanceof stdClass || ($rule->revision ?? '') !== ($record['revision'] ?? null)) {
                throw new DomainException('atf.invalid_header_snapshot');
            }
            if ($key === 'appearance') {
                if (array_diff(array_keys((array)$rule),['revision','material','frame','image','typography','fit','height'])) {
                    throw new DomainException('atf.policy_target');
                }
                HeaderAppearance::design(['typography'=>$rule->typography ?? '']);
                if ((isset($rule->fit) && !in_array($rule->fit,['cover','contain','fill'],true))
                    || (isset($rule->height) && (!is_int($rule->height) || $rule->height < 100 || $rule->height > 800))) {
                    throw new DomainException('atf.policy_target');
                }
                self::appearance($config,$rule,['header']);
                continue;
            }
            [$device,$id] = array_pad(explode(':',$key,2),2,'');
            $patch = (array)($rule->patch ?? []);
            if (!in_array($device,self::HEADER_MODES,true) || !isset($blocks[$id])
                || count((array)$rule) !== 2 || array_diff(array_keys($patch),
                    ['zone','width','position','order','style','padding','max_width','text_align','anchor'])
                || af_fastnews_normalize_display_patch($patch,false) === null) {
                throw new DomainException('atf.policy_target');
            }
        }
    }

    public static function header(stdClass $config,array $record,string $family): array
    {
        $rules = (array)($config->defaults->headerVisual ?? []);
        if (!$rules) return [];
        self::validateHeader($config,$rules,$record);
        $projection = HeaderAppearance::project($record,$record['revision'],$family);
        $panel = $record['data']['header']['panel'];
        foreach ($rules as $key=>$rule) {
            if ($key === 'appearance') continue;
            [$device,$id] = explode(':',$key,2);
            $visual = null;
            $zone = 'panel';
            foreach ($projection['layout'][$device] ?? [] as $location=>$blocks) {
                if (!isset($blocks[$id])) continue;
                $zone = $location;
                $visual = $blocks[$id];
                unset($projection['layout'][$device][$location][$id]);
                break;
            }
            if ($visual === null || !isset($panel['blocks'][$id])) continue;
            $patch = (array)$rule->patch;
            $projection['layout'][$device][$patch['zone'] ?? $zone][$id] = array_replace($visual,$patch);
        }
        if (isset($rules['appearance'])) {
            $appearance = $rules['appearance'];
            $projection['design'] = HeaderAppearance::design(['typography'=>$appearance->typography ?? '',
                'material'=>isset($appearance->material) ? $config->materials->{$appearance->material}->base : '']);
            if (isset($appearance->fit)) $projection['visual']['banner_fit'] = $appearance->fit;
            if (isset($appearance->height)) $projection['visual']['banner_height'] = $appearance->height;
        }
        return $projection;
    }

    public static function css(stdClass $config,array $policies,array $textures = []): string
    {
        $root = 'html[data-atf-build-family="'.$config->id.'"] > body.atf-active';
        $css = '';
        foreach (['personal','element'] as $kind) {
            foreach ($policies[$kind] ?? [] as $surface=>$rule) {
                $rule = (object)$rule;
                $attribute = '[data-atf-'.$kind.'-policy="'.$surface.'"]';
                $scope = $surface === 'theme' ? ':is('.$root.$attribute.','.$root.' '.$attribute.')' : $root.' '.$attribute;
                if (isset($rule->accent)) {
                    $vars = ['--atf-color-accent','--atf-theme-accent','--atf-post-accent','--af-profile-accent',
                        '--af-element-accent','--af-cs-accent'];
                    $accent = $rule->accent;
                    if ($kind === 'personal' && ($rule->mode ?? '') !== 'adaptive'
                        && (!isset($rule->overrides) || in_array('accent',$rule->overrides,true))) {
                        $accent = 'var(--atf-owner-'.$surface.'-accent,'.$accent.')';
                    }
                    $css .= $scope.'{'.implode('',array_map(static fn($var)=>$var.':'.$accent.';',$vars)).'}';
                }
                if (isset($rule->material)) {
                    $css .= $scope.'{background:'.Recipe::paint($config->materials->{$rule->material}).'}';
                }
            }
        }
        foreach ($policies['forum'] ?? [] as $target=>$rule) {
            $rule = (object)$rule;
            foreach (['accent','text','material','font','weight',...array_keys(self::FORUM_NUMBERS)] as $field) {
                if (!isset($rule->$field)) continue;
                $scope = $root.' :is(.atf-forum-card,.atf-forum-category__header,.atf-forumdisplay__category-header)[data-atf-forum-'.strtolower($field).'="'.$target.'"]';
                if ($field === 'material') {
                    $material = $config->materials->{$rule->material};
                    $selector = $scope.':is(.atf-forum-category__header,.atf-forumdisplay__category-header),'.$scope.' > .atf-forum-card__art,'.$scope.':not(:has(> .atf-forum-card__art))::before';
                    $css .= $selector.'{'.Recipe::appearance($material,$textures[$material->texture->resourceRevisionId ?? 0] ?? '').'}';
                    continue;
                }
                $value = $rule->$field;
                $paint = match ($field) {
                    'accent'=>'--atf-color-accent:'.$value.';--atf-theme-accent:'.$value.';--atf-color-link:'.$value,
                    'text'=>'--atf-color-text:'.$value.';--atf-color-text-muted:'.$value.';color:'.$value,
                    'font'=>'font-family:'.self::FORUM_FONTS[$value],
                    'weight'=>'font-weight:'.$value,
                    'titleSize'=>'font-size:'.$value.'px',
                    'padding'=>'padding:'.$value.'px',
                    'gap'=>'gap:'.$value.'px',
                    'radius'=>'border-radius:'.$value.'px;--atf-surface-frame-radius:'.$value.'px',
                    'minHeight'=>'min-block-size:'.$value.'px',
                    'x'=>'--atf-forum-image-x:'.$value.'%',
                    'y'=>'--atf-forum-image-y:'.$value.'%',
                    'scale'=>'--atf-forum-image-scale:'.($value/100),
                    'brightness','contrast','saturation'=>'--atf-forum-art-'.$field.':'.$value.'%',
                    default=>'--atf-card-'.$field.'-strength:'.$value.'%',
                };
                if (in_array($field,['font','weight','titleSize'],true)) $scope .= ' :is(.atf-forum-card__title,.atf-forum-category__title,#atf-forumdisplay-title)';
                $css .= $scope.'{'.$paint.'}';
            }
        }
        if (!empty($policies['forum'])) {
            $scope = $root.' :is(.atf-forum-card,.atf-forum-category__header,.atf-forumdisplay__category-header)';
            $css .= $scope.' > .atf-forum-managed-art{--atf-forum-image-position:var(--atf-forum-image-x,50%) var(--atf-forum-image-y,50%);'
                .'--atf-forum-image-filter:brightness(var(--atf-forum-art-brightness,100%)) contrast(var(--atf-forum-art-contrast,100%)) saturate(var(--atf-forum-art-saturation,100%))}';
            $css .= $scope.' > .atf-forum-ornament{position:absolute;inset-block-start:.35rem;inset-inline-end:.35rem;inline-size:clamp(1.25rem,12%,4rem);max-block-size:3.5rem;object-fit:contain;pointer-events:none;z-index:1}';
            $css .= $root.' :is(.atf-forum-category__header,.atf-forumdisplay__category-header) > .atf-forum-managed-art{position:absolute;inset:0;pointer-events:none;z-index:-1}'
                .$root.' .atf-forumdisplay__category-header[data-atf-forum-style]{position:relative;isolation:isolate}'
                .$root.' .atf-forumdisplay__category-header > .atf-forum-managed-art{background:var(--atf-forum-image) var(--atf-forum-image-position,center)/cover no-repeat;filter:var(--atf-forum-image-filter,none)}';
            $css .= $scope.'[data-atf-forum-background="none"]::before{--atf-forum-image:none}';
            $css .= $root.' .atf-forum-category__header:is([data-atf-forum-material],:has(> .atf-forum-managed-art))::after{background:none}';
        }
        if (!empty($policies['personal']) || !empty($policies['element'])) {
            $css .= '.atf-policy-decoration{display:contents;pointer-events:none}'
                .'[data-atf-policy-frame] > .atf-frame{display:none}'
                .'.atf-policy-ornament{inline-size:min(7rem,30%);max-block-size:5rem;object-fit:contain;pointer-events:none}'
                .'.atf-policy-emblem{display:inline-flex;align-items:center;gap:.35rem;color:var(--af-element-accent,currentColor)}';
        }
        $header = (object)($policies['header']['appearance'] ?? []);
        if (isset($header->material)) {
            $css .= $root.' .atf-header-zones__frame{background:'.Recipe::paint($config->materials->{$header->material}).'}';
        }
        return $css;
    }

    public static function resources(stdClass $config): array
    {
        $ids = [];
        foreach ([$config->policies->personalAppearance,$config->policies->elementTheme,
            $config->defaults->headerVisual ?? [],$config->defaults->forumVisual ?? []] as $map) {
            foreach ($map as $rule) {
                foreach (['ornament','image','background'] as $field) {
                    $id = $rule->$field->resourceRevisionId ?? 0;
                    if ($id) $ids[$id] = $id;
                }
            }
        }
        return array_values($ids);
    }
}
