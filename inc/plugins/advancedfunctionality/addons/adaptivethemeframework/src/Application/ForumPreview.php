<?php
declare(strict_types=1);

namespace ATF\Application;

use AF_Admin_UI as UI;
use ATF\Assets\Catalog;
use ATF\Assets\Compatibility;
use ATF\Assets\HeaderAppearance;
use ATF\Frames\Geometry;
use ATF\Families\VisualPolicy;
use ATF\Frames\Renderer;
use ATF\Tokens\Resolver;
use ATF\Components\VisualContract;
use DomainException;

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) { die('No direct access'); }

require_once __DIR__.'/StudioText.php';
require_once dirname(__DIR__, 3).'/advancedappearance/surfaces.php';
require_once dirname(__DIR__).'/Frames/Renderer.php';
require_once dirname(__DIR__).'/Assets/HeaderAppearance.php';
require_once dirname(__DIR__).'/Families/VisualPolicy.php';

/** The scenario adapters pass prepared models to the forum's actual presentations. */
final class ForumPreview
{
    private const SCENARIOS = [
        'index-grid'=>['adaptivethemeframework',['index','header','navigation']],
        'index-full'=>['adaptivethemeframework',['index','header','navigation']],
        'forum-display'=>['adaptivethemeframework',['forum']],
        'editor'=>['adaptivethemeframework',['showthread','postbit','compose']],
        'statistics'=>['adaptivethemeframework',['index','forum']],
        'thread'=>['adaptivethemeframework',['showthread','postbit','compose']],
        'profile'=>['adaptivethemeframework',['profile']],
        'profile-long'=>['adaptivethemeframework',['profile']],
        'sheet'=>['charactersheets',[]],
        'application'=>['charactersheets',['showthread','postbit']],
        'inventory'=>['advancedinventory',[]],
        'shop'=>['advancedshop',[]],
        'combat'=>['advancedcombatsystem',[]],
        'modal'=>['adaptivethemeframework',['modals']],
        'navigation'=>['advancedmenu',['navigation']],
        'header'=>['fastnews',['index','header']],
    ];

    private const ADDON_STYLES = [
        'sheet'=>['charactersheets/assets/charactersheets.css'],
        'application'=>['charactersheets/assets/charactersheets.css','advancedthreadfields/assets/advancedthreadfields.css'],
        'inventory'=>['advancedinventory/assets/advancedinventory.css'],
        'shop'=>['advancedshop/assets/advancedshop.css'],
        'combat'=>['advancedcombatsystem/assets/presentation.css'],
        'navigation'=>['advancedmenu/assets/advancedmenu.css'],
    ];

    private array $sprites = [];
    private array $resources = [];
    private array $source = [];
    private array $publishedHeader = [];
    private array $layoutClasses = [];
    private array $issues = [];
    private array $framePlans = [];

    public function __construct(private readonly ?array $view, private readonly string $family,
        private readonly int $viewport, private readonly int $container, private readonly string $personal = 'configured',
        private readonly int $paletteRevision = 0)
    {
        $this->sprites[$family] = Geometry::sprite($family)['markup'];
    }

    public static function scenarios(): array
    {
        return array_keys(self::SCENARIOS);
    }

    public static function active(string $id): bool
    {
        $owner = self::SCENARIOS[$id][0] ?? null;
        if ($owner === null || ($owner !== 'adaptivethemeframework' && !af_is_addon_enabled($owner))) return false;
        return match ($id) {
            'application' => af_is_addon_enabled('advancedthreadfields'),
            'navigation' => function_exists('af_advancedmenu_render_frontend_nav'),
            'inventory' => function_exists('af_advinv_render_tab_cards'),
            default => true,
        };
    }

    private static function text(string $id): string
    {
        return StudioText::label('forum_preview_'.$id);
    }

    private static function template(string $addon, string $name, array $values): string
    {
        global $lang;
        $labels = get_object_vars($lang);
        foreach (['quick_reply','message_note','preview_post','post_reply','disable_smilies','replies','views',
            'forumbit_threads','forumbit_posts','af_advancedshop_btn_go_to_cart','af_advancedshop_btn_add_to_cart',
            'af_advancedshop_btn_buy'] as $key) {
            $labels[$key] = $labels[$key] ?? StudioText::raw('forum_preview_'.$key);
        }
        return af_aa_studio_template_fragment($addon.'/templates/'.$name.'.html',$values + ['language'=>$labels],false);
    }

    public function render(string $scenario): array
    {
        if (!self::active($scenario)) throw new \DomainException('atf.preview_scenario_disabled');
        global $mybb;
        $owner = self::SCENARIOS[$scenario][0];
        $this->loadTranslations($owner);
        $this->layoutClasses = ['af-rwd-enabled'];
        $this->loadVerifiedResources();
        $body = Geometry::closed(fn(): string => match ($scenario) {
            'index-grid','index-full'=>$this->applySurface('theme',$this->index($scenario === 'index-full')),
            'forum-display'=>$this->forum(),
            'editor'=>$this->editor(),
            'statistics'=>$this->statisticsPreview(),
            'thread'=>$this->applySurface('thread',$this->thread()),
            'profile','profile-long'=>$this->applySurface('profile',$this->profile($scenario === 'profile-long')),
            'sheet'=>$this->applySurface('character-sheet',$this->sheet()),
            'application'=>$this->application(),
            'inventory'=>$this->inventory(),
            'shop'=>$this->shop(),
            'combat'=>$this->combat(),
            'modal'=>$this->modal(),
            'navigation'=>$this->navigation(),
            'header'=>$this->header(),
        });
        $body = self::inert($body);
        $styles = self::styles($scenario,$this->family)
            .af_atf_page_settings_css((array)($mybb->settings ?? []),
                str_starts_with($scenario,'index-') || $scenario === 'header');
        $styles .= $this->background();
        $config = $this->view['resolved'] ?? null;
        if ($config) {
            try {
                $policies = VisualPolicy::validate($config,VisualContract::catalog(),$this->publishedHeader ?: null);
                $styles .= VisualPolicy::css($config,$policies,$this->materialTextures());
            } catch (DomainException $error) {
                $this->issues[] = StudioText::raw('policy_invalid').' · '.$error->getMessage();
            }
        }
        $styles .= $this->container > 0 ? '.atf-forum-preview-container{inline-size:'.$this->container.'px}' : '';
        return ['html'=>($this->source['backgroundPainted'] ?? '') . implode('',$this->sprites).'<div class="atf-forum-preview-container">'.$body.'</div>',
            'css'=>$styles,'classes'=>implode(' ',$this->layoutClasses),'tokens'=>$this->source['tokens'] ?? ($this->view['tokens'] ?? null),
            'issues'=>$this->issues,'header'=>str_contains($body,'data-atf-header-composition='),
            'background'=>isset($this->source['backgroundPainted']),'palette'=>isset($this->source['tokens']),'forumEffects'=>str_contains($body,'data-atf-instance-effect=')];
    }

    public function component(string $html,string $role,array $visual = []): array
    {
        $this->loadVerifiedResources();
        if ($role !== 'none') {
            $html = $this->frame($role,$html,null,$visual['material'] ?? null,$visual['recipe'] ?? null);
        }
        $css = Renderer::presetCss($this->family)
            .file_get_contents(dirname(__DIR__,2).'/assets/background-layer.css').$this->background();
        if ($this->container > 0) $css .= '.atf-forum-preview-container{inline-size:'.$this->container.'px}';
        return ['html'=>($this->source['backgroundPainted'] ?? '').implode('',$this->sprites)
                .'<div class="atf-forum-preview-container">'.$html.'</div>',
            'css'=>$css,'classes'=>'','tokens'=>$this->source['tokens'] ?? ($this->view['tokens'] ?? null),
            'issues'=>$this->issues,'header'=>false,'background'=>isset($this->source['backgroundPainted']),
            'palette'=>isset($this->source['tokens'])];
    }

    private function loadTranslations(string $owner): void
    {
        global $lang;
        if ($owner === 'adaptivethemeframework' || !function_exists('af_load_addon_lang')) return;
        $locale = explode('/', (string)($lang->language ?? ''), 2)[0] ?: null;
        if ($owner === 'fastnews') af_load_addon_lang($owner, true, $locale);
        af_load_addon_lang($owner, false, $locale);
    }

    private static function styles(string $scenario,string $family): string
    {
        $styles = ['adaptivethemeframework/assets/adaptivethemeframework.css',
            'adaptivethemeframework/assets/background-layer.css'];
        foreach (self::SCENARIOS[$scenario][1] as $surface) $styles[] = 'adaptivethemeframework/assets/surfaces/'.$surface.'.css';
        $styles = array_merge($styles,self::ADDON_STYLES[$scenario] ?? []);
        if (in_array($scenario,['thread','editor'],true) && af_is_addon_enabled('advancededitor')) $styles[] = 'advancededitor/assets/advancededitor_shell.css';
        if (in_array($scenario,['index-grid','index-full','statistics'],true) && af_is_addon_enabled('advancedstatistic')) {
            $styles[] = 'advancedstatistic/assets/advancedstatistic.css';
        }
        if (str_starts_with($scenario,'index-') && af_is_addon_enabled('advancedmenu')) {
            $styles[] = 'advancedmenu/assets/advancedmenu.css';
        }
        $css = Renderer::presetCss($family);
        foreach ($styles as $path) {
            $source = file_get_contents(AF_ADDONS.$path);
            if (is_string($source)) $css .= "\n".$source;
        }
        if (stripos($css,'</style') !== false) throw new \DomainException('atf.preview_styles');
        return $css;
    }

    public static function tokens(array $view): array
    {
        if (!StudioV1::allowed('assets') || !defined('ATF_CATALOG_SCHEMA_ENABLED') || ATF_CATALOG_SCHEMA_ENABLED !== true
            || empty($view['resolved']->defaults->palette)) return $view['tokens'];
        global $db;
        require_once dirname(__DIR__).'/Assets/Catalog.php';
        require_once dirname(__DIR__).'/Assets/Compatibility.php';
        $catalog = new Catalog($db);
        $id = $view['resolved']->defaults->palette;
        $family = $view['familyId'];
        $matrix = (new Compatibility($catalog))->matrix($family,true,[$id]);
        if (empty($matrix[$id]['selectable']) || $matrix[$id]['role'] !== 'palette') return $view['tokens'];
        $passport = json_decode($catalog->revision($id)['passport_json'],true,64,JSON_THROW_ON_ERROR);
        return self::applyPalette($view,$passport,$matrix[$id]);
    }

    private static function applyPalette(array $view,array $passport,array $entry): array
    {
        $family = $view['familyId'];
        $colors = Compatibility::palette($passport['colors'],$passport['overrides'] ?? [],$family);
        $colors = Compatibility::palette($colors,[$family=>$entry['palettePatch']],$family);
        return (new Resolver(Resolver::core()))->resolve($view['lineage'],['palette'=>$colors]);
    }

    private function loadVerifiedResources(): void
    {
        try {
            $this->loadResources();
        } catch (\Throwable $error) {
            $this->source = $this->resources = [];
            $this->issues[] = self::text('missing_resource');
        }
    }

    public function materialTextures(): array
    {
        $textures = [];
        $budget = 2097152;
        foreach ($this->view['resolved']->materials ?? [] as $material) {
            $id = $material->texture->resourceRevisionId ?? 0;
            if (!isset($this->resources[$id]['media']) || isset($textures[$id])) continue;
            $entry = $this->resources[$id];
            try {
                $texture = Renderer::texture($entry['media'],self::storage());
                $budget -= strlen($texture);
                if ($budget < 0) break;
                $textures[$id] = $texture;
            } catch (DomainException) {
                // Geometry and fill still render if a preview cannot load the texture.
            }
        }
        return $textures;
    }

    /** Load only this draft's pinned preview resources from the existing catalogue. */
    private function loadResources(): void
    {
        if (!$this->view || !StudioV1::allowed('assets') || !defined('ATF_CATALOG_SCHEMA_ENABLED') || ATF_CATALOG_SCHEMA_ENABLED !== true) return;
        global $db;
        require_once dirname(__DIR__).'/Assets/Catalog.php';
        require_once dirname(__DIR__).'/Assets/Compatibility.php';
        $config = $this->view['resolved'];
        $catalog = new Catalog($db);
        $ids = [];
        $palette = $this->paletteRevision ?: ($config->defaults->palette ?? 0);
        foreach (['palette','background','header'] as $role) {
            $id = $role === 'palette' ? $palette : ($config->defaults->$role ?? 0);
            if ($id) $ids[$id] = $role;
        }
        foreach ($config->frames as $frame) {
            $map = json_decode(json_encode($frame->passport,JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
            foreach (Geometry::libraryIds($map) as $id) $ids[$id] ??= 'artwork';
        }
        foreach (VisualPolicy::resources($config) as $id) $ids[$id] ??= 'policy';
        foreach ($config->materials as $material) {
            $id = $material->texture->resourceRevisionId ?? 0;
            if ($id) $ids[$id] ??= 'texture';
        }
        $matrix = (new Compatibility($catalog))->matrix($this->view['familyId'],true,array_keys($ids));
        foreach ($ids as $id=>$role) {
            $review = $matrix[$id] ?? [];
            if (empty($review['selectable']) || (in_array($role,['artwork','policy'],true)
                ? !in_array($review['role'],['ornament','svg','image','icon','texture','background'],true) : $review['role'] !== $role)) {
                $this->issues[] = self::text('missing_resource').' · '.$role.' #'.(int)$id;
                continue;
            }
            $row = $catalog->revision($id);
            $passport = json_decode($row['passport_json'],true,64,JSON_THROW_ON_ERROR);
            $this->resources[$id] = $passport;
            if (in_array($role,['palette','background','header'],true)) $this->source[$role] = $passport;
        }
        if (isset($this->source['palette'])) {
            $this->source['tokens'] = self::applyPalette($this->view,$this->source['palette'],$matrix[$palette]);
        }
    }

    private static function storage(): \ATF\Infrastructure\Storage
    {
        require_once dirname(__DIR__).'/Infrastructure/Storage.php';
        return \ATF\Infrastructure\Storage::configured();
    }

    private function background(): string
    {
        $media = $this->source['background']['media'] ?? null;
        if (!$media) return '';
        try {
            $data = Renderer::texture($media,self::storage());
            $effects = af_atf_background_effects($this->source['background']['legacyRecord']['effects'] ?? [],true);
            if ($effects === null) throw new \DomainException('atf.background_effects');
            // The normal background layer owns layout and the meaning of all custom properties.
            $vars = af_atf_background_tokens($effects,$data);
            $grain = file_get_contents(dirname(__DIR__,2).'/assets/film-grain.png');
            if ($grain !== false) $vars .= '--atf-bg-grain-image:url(data:image/png;base64,'.base64_encode($grain).');';
            $this->source['backgroundPainted'] = self::inert(af_atf_background_layer('atf-background-layer--page'));
            return 'body.atf-active{'.$vars.'}';
        } catch (\Throwable $error) {
            $this->issues[] = self::text('missing_resource').' · background';
            return '';
        }
    }

    private function frame(string $role,string $html,?int $width = null,?string $materialOverride = null,?string $recipeOverride = null): string
    {
        $frame = $this->view['resolved']->frames->$role ?? null;
        if (!$frame) return Renderer::preset($role,$this->family,$html);
        try {
            $family = $frame->family;
            $this->sprites[$family] ??= Geometry::sprite($family)['markup'];
            $size = null;
            if (($frame->passport->version ?? 1) === 2) $size = [$width ?? ($this->container ?: $this->viewport),$frame->height];
            $recipe = $recipeOverride ?? $frame->recipe ?? '';
            $materialId = $materialOverride ?? $recipe;
            $material = $this->view['resolved']->materials->$materialId ?? null;
            $effect = $this->view['resolved']->animations->$recipe ?? null;
            [, $library, $texture] = $this->frameResources($frame,$material);
            return Renderer::frame($role,$frame,$html,$material,$effect,$size,false,$texture,$library);
        } catch (\Throwable $error) {
            $this->issues[] = self::text('geometry').' · '.$role.' · '.($error instanceof \DomainException && str_starts_with($error->getMessage(),'atf.')
                    ? Renderer::diagnostic($error->getMessage()) : self::text('unavailable'));
            return Renderer::preset($role,$this->family,$html);
        }
    }

    private function frameResources(object $frame, ?object $material): array
    {
        $passport = json_decode(json_encode($frame->passport,JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
        $library = $media = [];
        foreach (Geometry::libraryIds($passport) as $id) {
            $media[$id] = $this->resources[$id]['media'] ?? throw new DomainException('atf.frame_symbol');
            $library[$id] = Geometry::libraryResource($id,$media[$id],$this->resources[$id]['decoration'] ?? []);
        }
        if ($library) $library = Renderer::artwork($library,$media,self::storage());
        $textureId = $material->texture->resourceRevisionId ?? 0;
        $texture = $textureId > 0 ? Renderer::texture($this->resources[$textureId]['media'] ?? [],self::storage()) : '';
        return [$passport,$library,$texture];
    }

    private function index(bool $full): string
    {
        $this->layoutClasses = ['atf-index-page','af-rwd-enabled','atf-forum-layout--'.($full ? 'full' : 'grid')];
        $cards = '';
        $selected = $this->view['policyForum'] ?? '';
        require_once dirname(__DIR__).'/Families/VisualPolicy.php';
        $targets = $selected === '' ? [] : \ATF\Families\VisualPolicy::forumTargets();
        $categories = array_filter($targets[$selected]['ancestors'] ?? [],
            static fn(string $key): bool => str_starts_with($key,'category:'));
        $category = str_starts_with($selected,'category:') ? $selected : (array_slice($categories,-1)[0] ?? '');
        $forum = str_starts_with($selected,'forum:') ? $selected : '';
        $rules = (array)($this->view['resolved']->defaults->forumVisual ?? []);
        $entries = [
            'discussion'=>['name'=>self::text('discussion')],'archive'=>['name'=>self::text('archive')],
            'workshop'=>['name'=>self::text('workshop')],'events'=>['name'=>self::text('events')],
        ];
        if ($forum !== '' && isset($targets[$forum])) {
            $entries = [$forum=>$targets[$forum]];
        } elseif ($category !== '') {
            $entries = array_slice(array_filter($targets,static fn($entry,$key)=>
                str_starts_with($key,'forum:') && in_array($category,$entry['ancestors'],true),ARRAY_FILTER_USE_BOTH),0,12,true);
        }
        $i = 0;
        foreach ($entries as $scope=>$entry) {
            $isNative = str_starts_with($scope,'forum:');
            $markup = self::template('adaptivethemeframework','forumbit_depth2_forum',[
                'forum'=>['fid'=>$isNative ? (int)substr($scope,6) : $i+1,
                    'name'=>$isNative ? UI::e($entry['name']) : $entry['name'],
                    'description'=>$isNative ? UI::e($entry['description']) : self::text('sample_message')],
                'forum_url'=>'#','threads'=>12+$i,'posts'=>84+$i,'lightbulb'=>['altonoff'=>self::text('new_posts'),'folder'=>'on'],
                'lastpost'=>self::template('adaptivethemeframework','forumbit_depth2_forum_lastpost',[
                    'lastpost_subject'=>self::text('archive'), 'lastpost_link'=>'#', 'lastpost_date'=>'12:30',
                    'lastpost_profilelink'=>self::text('sample_person'),
                ]),
            ]);
            $card = af_atf_index_group_forum_card(af_atf_index_mark_forum_card($markup, true));
            $rule = VisualPolicy::forumRule($rules,$scope,$targets);
            [$attrs,$art] = VisualPolicy::forumDecor($rule,$this->policyImage(...));
            if ($isNative && !isset($rule['background'])) $art .= $this->legacyForumArt((int)substr($scope,6));
            $attrs .= VisualPolicy::forumAttributes($rules,$scope,$targets);
            $card = preg_replace_callback('~^(<article\b[^>]*)(>)~',
                static fn($part)=>$part[1].$attrs.$part[2].$art,$card,1) ?? $card;
            $cards .= $this->decorate($card,'<!--atf-index-card-frame-->',$rule['frame'] ?? 'forum');
            $i++;
        }
        $rule = VisualPolicy::forumRule($rules,$category,$targets);
        [$attrs,$art] = VisualPolicy::forumDecor($rule,$this->policyImage(...));
        $headerAttrs = $attrs.VisualPolicy::forumAttributes($rules,$category,$targets);
        $category = self::template('adaptivethemeframework','forumbit_depth1_cat',[
            'forum'=>['fid'=>$category !== '' ? (int)substr($category,9) : 100,
                'name'=>UI::e($targets[$category]['name'] ?? StudioText::raw('forum_preview_discussion')),
                'description'=>isset($targets[$category]) ? UI::e($targets[$category]['description']) : self::text('sample_message')],
            'forum_url'=>'#','sub_forums'=>$cards,
        ]);
        $category = VisualContract::markNative($category,'~<section class="atf-forum-category"[^>]*>~',VisualContract::CATEGORY,true);
        $category = preg_replace_callback('~^(<section\b[^>]*)(>)~',static fn($part)=>$part[1].$attrs.$part[2],$category,1) ?? $category;
        $category = preg_replace_callback('~(<header class="atf-forum-category__header[^"]*")(>)~',
            static fn($part)=>$part[1].$headerAttrs.$part[2].$art,$category,1) ?? $category;
        $category = $this->decorate($category,'<!--atf-index-category-frame-->',$rule['frame'] ?? 'category');
        $stats = $this->statistics();
        $main = self::template('adaptivethemeframework','index',['forums'=>$category,'boardstats'=>$stats]);
        $main = str_replace('<!--atf-index-hero-->', $this->indexSection('header'), $main);
        $main = $this->decorate($main,'<!--atf-index-statistics-frame-->','statistics');
        return $this->indexSection('navigation').$this->decorate($main,'<!--atf-index-pun-frame-->','page');
    }

    private function legacyForumArt(int $fid): string
    {
        if (!StudioV1::allowed('assets')) return '';
        $record = af_atf_forum_legacy_record($fid);
        if (!$record || !$record['enabled'] || $record['cleared']) return '';
        $file = af_atf_background_file($record['image']);
        if ($file === null || filesize($file) > 524288) return '';
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        if (!in_array($mime,['image/png','image/jpeg','image/webp','image/avif'],true)) return '';
        $bytes = file_get_contents($file);
        if ($bytes === false) return '';
        $css = af_atf_forum_image_tokens($record['effects'],'data:'.$mime.';base64,'.base64_encode($bytes));
        return '<div class="atf-forum-card__art" style="'.UI::e($css).'" aria-hidden="true"></div>';
    }

    private function indexSection(string $section): string
    {
        if (!self::active($section)) return '';
        try {
            return $section === 'header' ? $this->header() : $this->navigation();
        } catch (\Throwable $error) {
            $this->issues[] = StudioText::raw('forum_preview_'.$section).' · '.StudioText::raw('forum_preview_unavailable');
            error_log('[ATF] preview index '.$section.' '.$error::class.' '.basename($error->getFile()).':'.$error->getLine());
            return '';
        }
    }

    /** Keep the native component in its grid cell, using the same adaptive tracks as Runtime. */
    private function decorate(string $markup,string $slot,string $role): string
    {
        $decoration = af_atf_component_frame($role,$this->family);
        $frame = $this->view['resolved']->frames->$role ?? null;
        if ($frame) {
            try {
                if (!isset($this->framePlans[$role])) {
                    $name = $frame->recipe ?? '';
                    $material = $this->view['resolved']->materials->$name ?? null;
                    $effect = $this->view['resolved']->animations->$name ?? null;
                    [$passport,$library,$texture] = $this->frameResources($frame,$material);
                    $recipe = Renderer::material($name,$material,$effect);
                    if ($effect) $recipe['motion'] = (array)$effect;
                    if (isset($recipe['texture'])) {
                        $recipe['texture'] = (array)$recipe['texture'];
                        $library[$recipe['texture']['resourceRevisionId']]['data'] = $texture;
                    }
                    if (isset($recipe['color'])) $recipe['color'] = (array)$recipe['color'];
                    $tracks = Geometry::adaptive($role,$frame->family,$passport,(float)$frame->width,(float)$frame->height,$library);
                    $entry = $tracks ? ['adaptive'=>$tracks,'recipe'=>$recipe] : [];
                    if (!$entry && $library) {
                        $plan = Geometry::inspect($role,$frame->family,$passport,(float)$frame->width,(float)$frame->height,null,false,$library);
                        $entry = ['plan'=>$plan];
                    }
                    $this->framePlans[$role] = [$entry,$library];
                }
                [$entry,$library] = $this->framePlans[$role];
                if (!$entry) return str_replace($slot,$decoration,$markup);
                $this->sprites[$frame->family] ??= Geometry::sprite($frame->family)['markup'];
                $overlay = isset($entry['adaptive']) ? Renderer::publishedFrame($entry,$library,$frame->family)
                    : Renderer::publishedDecoration($entry['plan'],$library);
                if ($overlay === '') return str_replace($slot,$decoration,$markup);
                $decoration = $decoration === ''
                    ? '<span class="atf-frame" data-atf-frame-role="'.UI::e($role).'" aria-hidden="true">'.$overlay.'</span>'
                    : substr($decoration,0,-7).$overlay.'</span>';
            } catch (\Throwable $error) {
                $this->issues[] = self::text('geometry').' · '.$role.' · '.($error instanceof DomainException
                    ? Renderer::diagnostic($error->getMessage()) : self::text('unavailable'));
            }
        }
        return str_replace($slot,$decoration,$markup);
    }

    private function forum(): string
    {
        $cards = '';
        foreach (['discussion','archive','workshop'] as $i=>$key) {
            $cards .= self::template('adaptivethemeframework','forumdisplay_thread',[
                'thread'=>['tid'=>$i+1,'subject'=>self::text($key),'threadlink'=>'#','profilelink'=>self::text('sample_person'),
                    'start_datetime'=>'12:00','lastpostlink'=>'#','replies'=>12,'views'=>84],
                'folder'=>'newfolder','folder_label'=>self::text('new_posts'),'lastpostdate'=>'12:30',
                'lastposterlink'=>self::text('sample_person'),'inline_edit_tid'=>$i+1,
            ]);
        }
        $cards = VisualContract::markNative($cards,'~<article class="atf-topic-card atf-card [^"]*" data-thread-id="[1-9][0-9]*"[^>]*>~',
            VisualContract::TOPIC_CARD,true);
        $list = self::template('adaptivethemeframework','forumdisplay_threadlist',['threads'=>$cards]);
        $target = $this->view['policyForum'] ?? '';
        $targets = $target === '' ? [] : VisualPolicy::forumTargets();
        $name = isset($targets[$target]) ? UI::e($targets[$target]['name']) : self::text('discussion');
        $markup = self::template('adaptivethemeframework','forumdisplay',[
            'foruminfo'=>['name'=>$name],'threadslist'=>$this->frame('category',$list),
        ]);
        return VisualPolicy::forumDisplay($markup,(array)($this->view['resolved']->defaults->forumVisual ?? []),
            $target,$targets,$this->policyImage(...),fn($role)=>af_atf_component_frame($role,$this->family),true);
    }

    private function thread(): string
    {
        $post = '';
        foreach ([1,2] as $i) {
            $body = self::template('adaptivethemeframework','postbit_classic',[
                'post'=>['pid'=>$i,'uid'=>$i,'usertitle'=>self::text('sample_role'),
                    'af_atf_slots'=>['post.author.identity'=>self::text('sample_person'),
                        'post.author.rail'=>self::text('replies').' · 12','post.author.profile_fields'=>self::text('sample_role')],
                    'message'=>'<p>'.self::text('sample_message').'</p>','af_atf_meta_line'=>'<time>12:30</time>',
                    'af_atf_frame_post'=>isset($this->view['resolved']->frames->post) ? '' : af_atf_component_frame('post',$this->family)],
            ]);
            $body = VisualContract::markNative($body,'~<article class="post classic atf-post [^"]*"[^>]*>~','atf.postbit.composition',true);
            $post .= $this->applySurface('postbit',isset($this->view['resolved']->frames->post) ? $this->frame('post',$body) : $body);
        }
        $reply = $this->editor();
        $this->layoutClasses[] = 'af-apui-thread-page';
        $breadcrumbs = self::template('adaptivethemeframework','nav',[
            'nav'=>self::template('adaptivethemeframework','nav_bit',['navbit'=>['url'=>'#','name'=>self::text('index_grid')]]),
            'activebit'=>self::template('adaptivethemeframework','nav_bit_active',['navbit'=>['name'=>self::text('discussion')]]),
        ]);
        $breadcrumbs = VisualContract::markNative($breadcrumbs,'~<nav class="navigation atf-breadcrumbs"[^>]*>~',
            VisualContract::BREADCRUMBS,true);
        return self::template('adaptivethemeframework','showthread',[
            'thread'=>['subject'=>self::text('discussion'),'uid'=>1,'replies'=>2],'posts'=>$post,'quickreply'=>$reply,
            'atf_thread_banner_frame'=>af_atf_component_frame('thread-banner',$this->family),
            'atf_thread_meta'=>self::text('sample_person').' · 12:00','atf_thread_breadcrumbs'=>$breadcrumbs,
        ]);
    }

    private function statistics(): string
    {
        $sample = '<div class="af_as_recent_item">'.self::text('archive').'</div>';
        $stats = af_atf_render_index_statistics(self::text('statistics'),self::text('events'),$sample,
            self::text('sample_person'),'',[ [self::text('replies'),12] ],self::text('new_posts'),
            self::text('sample_person'),[[self::text('views'),84]],'');
        return VisualContract::markNative($stats,'~<div class="af_as_section atf-statistics"[^>]*>~','atf.index.statistics',true);
    }

    private function statisticsPreview(): string
    {
        $this->layoutClasses[] = 'atf-index-page';
        $section = '<section class="atf-index__section atf-index__statistics" aria-label="'.self::text('statistics').'">'
            .'<!--atf-index-statistics-frame-->'.$this->statistics().'</section>';
        return $this->decorate($section,'<!--atf-index-statistics-frame-->','statistics');
    }

    private function editor(): string
    {
        $reply = self::template('adaptivethemeframework','showthread_quickreply',['tid'=>1,'reply_subject'=>self::text('discussion')]);
        if (af_is_addon_enabled('advancededitor')) {
            require_once AF_ADDONS.'advancededitor/shell.php';
            $buttons = [];
            foreach (['bold'=>'B','italic'=>'I','underline'=>'U','quote'=>'❝','code'=>'</>'] as $cmd=>$icon) {
                $buttons[] = ['cmd'=>$cmd,'title'=>StudioText::raw('forum_preview_'.$cmd),'label'=>$icon,'iconClass'=>''];
            }
            $toolbar = af_advancededitor_shell_toolbar($buttons,['sections'=>[
                ['type'=>'group','items'=>array_column($buttons,'cmd')],
            ]]);
            $reply = af_advancededitor_render_shells($reply,$toolbar,false);
        }
        $reply = VisualContract::markNative($reply,'~<form\b[^>]*\bid="quick_reply_form"[^>]*>~',
            'atf.thread.editor',true);
        return $this->decorate($reply,'<!--atf-thread-editor-frame-->','thread-editor');
    }

    private function profile(bool $long): string
    {
        $name = self::text('sample_person');
        $context = ['uid'=>0,'owner_uid'=>0,'username'=>$name,'identity'=>['formattedname'=>$name,
            'usertitle'=>self::text('sample_role'),'memregdate'=>'01.02.2025','memlastvisitdate'=>'12:30','timeonline'=>'12 h'],
            'avatars'=>['primary_avatar'=>self::picture()],
            'native'=>['profilefields'=>'<tr><td>'.self::text('discussion').'</td><td>'
                .str_repeat(self::text('sample_message').' ',$long ? 12 : 1).'</td></tr>','signature'=>'']];
        $hero = function_exists('af_apui_render_atf_profile_hero') && af_is_addon_enabled('advancedprofileui')
            ? af_apui_render_atf_profile_hero($context + ['studio_preview'=>true]) : '<h1>'.$name.'</h1>';
        $nav = function_exists('af_apui_render_atf_profile_navigation') && af_is_addon_enabled('advancedprofileui')
            ? af_apui_render_atf_profile_navigation($context) : '';
        $profile = self::template('adaptivethemeframework','member_profile',[
            'memprofile'=>['uid'=>0],'atf_profile_hero'=>$this->frame('avatar',$hero),'atf_profile_navigation'=>$nav,
            'atf_profile_main'=>af_adaptivethemeframework_render_profile_main($context),
            'atf_profile_extra'=>'<p>'.self::text('sample_message').'</p>',
        ]);
        if (self::active('combat')) {
            $profile = preg_replace_callback('~(data-panel="combat"[^>]*>)(</section>)~',
                fn(array $m): string => $m[1].$this->combat().$m[2],$profile,1);
        }
        $profile = VisualContract::markNative($profile,'~<section class="atf-profile-native"[^>]*>~','mybb.profile.fields',true);
        if (isset($this->view['resolved']->frames->profile)) return $this->frame('profile',$profile);
        return $profile;
    }

    private static function picture(): string
    {
        $path = rtrim(MYBB_ROOT,'/').'/images/default_avatar.png';
        if (!is_file($path) || filesize($path) > 262144) return '';
        return 'data:image/png;base64,'.base64_encode(file_get_contents($path));
    }

    private function policyImage(int $id): string
    {
        $media = $this->resources[$id]['media'] ?? null;
        if (!$media) return '';
        try {
            $library = Renderer::artwork([$id=>[]],[$id=>$media],self::storage());
            return $library[$id]['data'];
        } catch (\Throwable $error) {
            $this->issues[] = self::text('missing_resource').' · #'.$id;
            return '';
        }
    }

    private function applySurface(string $surface,string $html): string
    {
        $config = $this->view['resolved'] ?? null;
        if (!$config) return $html;
        require_once dirname(__DIR__).'/Contracts/RuntimeV1.php';
        $personal = $config->policies->personalAppearance->$surface ?? null;
        $element = $config->policies->elementTheme->$surface ?? null;
        if (!af_is_addon_enabled('advancedappearance')) $personal = null;
        if (!af_is_addon_enabled('advancedelementtheme')) $element = null;
        $mode = $this->personal === 'configured' ? ($personal->mode ?? 'adaptive') : $this->personal;
        $scope = \ATF\Contracts\RuntimeV1::scope($surface,$mode,true,$this->personal === 'opt-out',true,true,'full',false);
        if ($scope['appearance'] === 'base') $personal = null;
        $attrs = $personal ? ' data-atf-personal-policy="'.UI::e($surface).'" data-atf-personal-mode="'.UI::e($mode)
            .'" data-atf-personal-motion="'.UI::e($personal->motion ?? 'minimal').'"' : '';
        if ($element && in_array($scope['element'],['local','sheet'],true)) {
            $attrs .= ' data-atf-element-policy="'.UI::e($surface).'" data-atf-element-motion="'.UI::e($element->motion ?? 'minimal')
                .'" data-atf-motion-budget="'.(int)($element->effectBudget ?? 0).'"';
            if (!empty($element->chip) || isset($element->icon)) {
                $budget = min((int)($element->effectBudget ?? 0),($element->motion ?? 'minimal') === 'moderate' ? 50 : 100);
                $motion = $scope['element'] === 'sheet' && $budget > 0
                    ? ' data-atf-animated style="--atf-preview-element-lift:-'.($budget / 35).'px"' : '';
                $html = '<p class="atf-meta" data-atf-element-emblem'.$motion.'>'.(isset($element->icon)
                    ? af_adaptivethemeframework_frame_icon($element->icon,$this->family) : '')
                    .(!empty($element->chip) ? StudioText::label('policy_sample_element') : '').'</p>'.$html;
            }
        }
        $active = $element ?? $personal;
        if ($active) {
            $id = $active->ornament->resourceRevisionId ?? 0;
            if ($id) {
                $data = $this->policyImage($id);
                if ($data !== '') $html = '<img class="atf-policy-ornament" alt="" src="'.UI::e($data).'">'.$html;
            }
            if (isset($active->frame)) $html = $this->frame($active->frame,$html,null,$active->material ?? null);
        }
        return $attrs === '' ? $html : '<section'.$attrs.'><div class="atf-policy-surface">'.$html.'</div></section>';
    }

    private function application(): string
    {
        require_once AF_ADDONS.'advancedthreadfields/application-presentation.php';
        $template = af_atf_shipped_templates()['display_block'] ?? throw new DomainException('atf.preview_scenario_disabled');
        $application = strtr($template,[
            '{$wikiHeader}'=>af_atf_application_header(self::text('sample_person')),
            '{$wikiInfobox}'=>'',
            '{$wikiContent}'=>af_atf_application_section(' af-atf-field af-atf-field-background',1,
                self::text('sample_role'),'<p>'.self::text('sample_message').'</p>'),
        ]);
        $application = VisualContract::markNative('<div class="af-atf-inpost">'.$application.'</div>',
            '~<div class="af-atf-display"[^>]*>~','atf.charactersheet.application',true);
        $marker = '<!--atf-preview-application-->';
        $page = self::template('charactersheets','af_cs_page_modal',[
            'page_title'=>StudioText::label('policy_surface_application'),'af_cs_content'=>$marker,
        ]);
        return $this->applySurface('application',str_replace($marker,$application,$page));
    }

    private function sheet(): string
    {
        $progress = self::template('charactersheets','blocks/progress',[
            'level'=>5,'exp_label'=>'120 / 240 XP','percent'=>50]);
        $stats = self::template('charactersheets','blocks/attributes',[
            'attributes_pool_max'=>30,'attributes_can_edit'=>'0','attributes_rows_html'=>'<dl><dt>HP</dt><dd>18 / 24</dd></dl>']);
        $sheet = self::template('charactersheets','charactersheet_inner',[
            'sheet_title'=>self::text('sample_person'),'sheet_name_ru'=>self::text('sample_person'),'sheet_id'=>0,
            'sheet_portrait_url'=>self::picture(),'sheet_progress_html'=>$progress,'sheet_attributes_html'=>$stats,
            'sheet_info_table_html'=>'<p>'.self::text('sample_role').'</p>','sheet_mechanics_title'=>self::text('workshop'),
            'sheet_mechanics_html'=>'<p>'.self::text('sample_message').'</p>',
        ]);
        $tabs = ['application'=>'<p>'.self::text('sample_message').'</p>'];
        foreach (['skills','knowledge','abilities','equipment'] as $tab) {
            $tabs[$tab] = self::template('charactersheets','blocks/'.$tab,[
                'skills_html'=>'<p>'.self::text('sample_action').'</p>',
                'knowledge_selected_items_html'=>'<p>'.self::text('archive').'</p>',
                'equipment_html'=>'<p>'.self::text('sample_item').'</p>',
                'abilities_html'=>'<p>'.self::text('sample_action').'</p>',
            ]);
        }
        foreach ($tabs as $tab=>$html) {
            $sheet = preg_replace_callback('~(data-afcs-tab-content="'.$tab.'"[^>]*>)\s*(</div>)~',
                static fn(array $m): string => $m[1].$html.$m[2],$sheet,1);
        }
        return $this->frame('card',VisualContract::markNative($sheet,'~<div class="af-cs-page(?: [^"]*)?"[^>]*>~',
            'atf.charactersheet.page',true));
    }

    private function inventory(): string
    {
        if (!function_exists('af_advinv_render_tab_cards')) throw new \DomainException('atf.preview_scenario_disabled');
        $items = [
            ['id'=>1,'uid'=>0,'title'=>self::text('sample_item'),'qty'=>2,'icon'=>self::picture(),'subtype'=>'item'],
            ['id'=>2,'uid'=>0,'title'=>self::text('sample_relic'),'qty'=>1,'icon'=>self::picture(),'subtype'=>'item'],
        ];
        $items[1] += ['entity'=>'equipment','equip_slot'=>'head'];
        $content = af_advinv_render_tab_cards($items,false,false,['head'=>2]);
        $markup = self::template('advancedinventory','advancedinventory_inventory_inner',[
            'user'=>['username'=>self::text('sample_person')],'ownerUid'=>0,'defaultTab'=>'items','walletCreditsLabel'=>self::text('credits'),
            'walletCreditsMajor'=>'120','walletCreditsSymbol'=>'✦','walletAbilityLabel'=>self::text('abilities'),
            'walletAbilityMajor'=>'8','walletAbilitySymbol'=>'◆','firstPanelHtml'=>$content,
        ]);
        return $this->frame('card',VisualContract::markNative($markup,'~<div class="af-inv-page [^"]*"[^>]*>~',
            'atf.inventory.page',true));
    }

    private function shop(): string
    {
        $cards = '';
        foreach (['sample_item','sample_relic'] as $i=>$key) {
            $cards .= self::template('advancedshop','advancedshop_product_card',[
                'slot_id'=>$i+1,'slot_product_anchor'=>'product-'.$i,'slot_rarity'=>'normal','slot_title'=>self::text($key),
                'slot_icon'=>self::picture(),'slot_short'=>self::text('sample_message'),'slot_price'=>24+$i*12,
                'slot_kb_type'=>'item','slot_rarity_label'=>self::text('common'),'slot_currency_symbol'=>'✦','slot_kb_url'=>'#',
            ]);
        }
        $category = self::template('advancedshop','advancedshop_shop_category',[
            'cat_title'=>self::text('workshop'),'cat_url'=>'#','cat_name'=>self::text('workshop'),
        ]);
        $markup = self::template('advancedshop','advancedshop_shop',[
            'shop_code'=>'preview','shop_title'=>self::text('shop'),'balance_badge'=>'120 ✦','cart_url'=>'#',
            'cats'=>$category,'slotsHtml'=>$cards,
        ]);
        return $this->frame('card',VisualContract::markNative($markup,'~<div class="af-shop-wrap"[^>]*>~','atf.shop.page',true));
    }

    private function combat(): string
    {
        require_once AF_ADDONS.'advancedcombatsystem/modules/Presentation/CombatCard.php';
        $markup = \AF_ACS_CombatCard::render([
            'mechanics_confirmed'=>true,'actors'=>[self::text('sample_person')],'label'=>self::text('combat'),
            'round'=>1,'ap'=>2,'boundaries'=>[],'spawns'=>[],'details'=>[[
                'actor_name'=>self::text('sample_person'),'ability_key'=>self::text('sample_action'),'outcome'=>'success',
                'target_names'=>[self::text('sample_opponent')],'costs'=>[],'strikes'=>[[
                    'original_target'=>2,'target_id'=>2,'outcome'=>'success','damage'=>6,'events'=>[],'reactions'=>[],
                    'rolls'=>[],'components'=>[],'formulas'=>[],'causes'=>[],
                ]],'mechanics'=>[],'prepared'=>[],'spawns'=>[],
            ]],
        ]);
        $markup = VisualContract::markNative($markup,'~<aside class="af-acs-card"[^>]*>~','atf.acs.combat-result',true);
        return $this->frame('card',$markup);
    }

    private function modal(): string
    {
        $content = self::template('adaptivethemeframework','error_inline',['title'=>self::text('modal'),'errorlist'=>'<li>'.self::text('sample_message').'</li>']);
        $dialog = '<dialog class="atf-modal-dialog atf-modal-framed" data-atf-preview-dialog aria-labelledby="atf-preview-modal-title">'
            .'<header class="atf-modal-header"><h2 id="atf-preview-modal-title" class="atf-modal-title">'.self::text('modal').'</h2></header>'
            .'<div class="atf-modal-body">'.$this->frame('modal',$content).'</div><footer class="atf-modal-footer">'
            .'<button type="button" class="atf-button" autofocus data-atf-preview-close-dialog>'.self::text('close_dialog').'</button>'
            .'</footer></dialog>';
        return '<button type="button" class="atf-button" data-atf-preview-open-dialog>'.self::text('open_dialog').'</button>'
            .af_atf_modal_host_markup($dialog,true);
    }

    private function navigation(): string
    {
        if (!function_exists('af_advancedmenu_render_frontend_nav')) throw new \DomainException('atf.preview_scenario_disabled');
        $this->layoutClasses[] = 'af-advancedmenu-layout';
        $items = [];
        foreach (['discussion','archive','workshop','events'] as $id) {
            $items[] = self::template('advancedmenu','advancedmenu',[
                'af_am_location'=>'main','af_am_slug'=>$id,'af_am_title'=>self::text($id),'af_am_url'=>'#',
                'af_am_icon'=>af_adaptivethemeframework_frame_icon('chat',$this->family),
            ]);
        }
        $markup = af_advancedmenu_render_frontend_nav(['main'=>implode('',array_slice($items,0,3)),
            'secondary'=>$items[3],'drawer'=>'<ul class="af-am-drawer-list">'.implode('',$items).'</ul>']);
        $markup = VisualContract::markNative($markup,'~<div class="af-am-shell af-am-navigation"[^>]*>~','atf.menu.navigation',true);
        $markup = VisualContract::markNative($markup,'~<div class="af-am-rail">~',VisualContract::MENU_RAIL,true);
        if (isset($this->view['resolved']->frames->navigation)) return $this->frame('navigation',$markup);
        return preg_replace_callback('~<div class="af-am-rail"[^>]*>~', fn(array $tag): string =>
            $tag[0].af_atf_component_frame('navigation', $this->family), $markup, 1) ?? $markup;
    }

    private static function managedBanner(string $url): string
    {
        global $mybb;
        $base = rtrim((string)$mybb->settings['bburl'],'/').'/';
        $relative = str_starts_with($url,$base) ? substr($url,strlen($base)) : ltrim($url,'/');
        if (!preg_match('~^uploads/af_atf_backgrounds/[a-f0-9]{32}\.(?:jpg|png|webp|avif)$~D',$relative)) return '';
        $root = realpath(rtrim(MYBB_ROOT,'/').'/uploads/af_atf_backgrounds');
        if ($root === false) return '';
        $path = $root.'/'.basename($relative);
        if (realpath($path) !== $path || !is_file($path)) return '';
        $size = filesize($path);
        if ($size === false || $size < 1 || $size > 2097152) return '';
        $bytes = file_get_contents($path,false,null,0,2097153);
        if ($bytes === false || strlen($bytes) !== $size) return '';
        $facts = @getimagesizefromstring($bytes);
        $mime = $facts['mime'] ?? '';
        if (!in_array($mime,['image/png','image/jpeg','image/webp','image/avif'],true)) return '';
        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    private function header(): string
    {
        $this->loadTranslations('fastnews');
        require_once AF_ADDONS.'fastnews/header-panel-render.php';
        require_once dirname(__DIR__,2).'/header-zones.php';
        $family = af_atf_resolve_visual_family($this->family);
        $header = af_forum_header_defaults();
        $header['show_logo'] = false;
        $header['show_banner'] = true;
        $art = file_get_contents(dirname(__DIR__,2).'/assets/warp-city.svg');
        if (is_string($art)) $header['_atfStudioArt'] = 'data:image/svg+xml;base64,'.base64_encode($art);
        $header['show_title'] = true;
        $header['title'] = self::text('discussion');
        $record = $this->publishedHeader ?: HeaderAppearance::published();
        $this->publishedHeader = $record;
        $publishedHeader = $record['data']['header'] ?? [];
        $asset = $publishedHeader['banner_url'] ?? '';
        if ($asset !== '') {
            $image = self::managedBanner($asset);
            if ($image !== '') $header['_atfStudioArt'] = $image;
            else $this->issues[] = self::text('missing_resource').' · AFN';
        }
        $header['show_banner'] = $publishedHeader['show_banner'] ?? true;
        $published = $publishedHeader['panel'] ?? [];
        $blocks = array_slice($published['blocks'] ?? [],0,20,true);
        if (!$blocks) {
            $blocks = ['hero'=>['type'=>'text','width'=>12],'notices'=>['type'=>'news','width'=>12],
                'links'=>['type'=>'links','width'=>12]];
        }
        $panel = ['blocks'=>$blocks,'composition'=>$published['composition'] ?? ['base'=>[
            'hero'=>['zone'=>'hero'],'notices'=>['zone'=>'panel'],'links'=>['zone'=>'below'],
        ]]];
        $modules = [];
        foreach ($blocks as $id=>$block) {
            $type = $block['type'];
            $title = af_fastnews_panel_types()[$type] ?? self::text('header');
            $module = $this->headerModule($type,$block,$header,$family);
            $modules[$id] = ['type'=>$type,'title'=>$title,'welcome_title_only'=>false,'html'=>$module];
        }
        if (isset($this->source['header'])) {
            try {
                $passport = $this->source['header'];
                $projection = HeaderAppearance::project($record,$passport['afnRevision'],$this->family);
                $header = array_replace($header,$projection['visual']);
                $header['_atfAppearance'] = $projection + ['design'=>$passport['design'] ?? []];
            } catch (\Throwable $error) {
                $this->issues[] = self::text('missing_resource').' · header';
            }
        }
        if (!empty((array)($this->view['resolved']->defaults->headerVisual ?? []))) {
            try {
                $config = $this->view['resolved'];
                $projection = VisualPolicy::header($config,$record,$this->family);
                $header = array_replace($header,$projection['visual']);
                $header['_atfAppearance'] = $projection;
                $appearance = $config->defaults->headerVisual->appearance ?? null;
                $image = $appearance->image->resourceRevisionId ?? 0;
                if ($image && ($data = $this->policyImage($image)) !== '') {
                    $header['_atfStudioArt'] = $data;
                    $header['show_banner'] = true;
                }
            } catch (DomainException $error) {
                $this->issues[] = StudioText::raw('policy_afn_snapshot');
            }
        }
        if (empty($published['composition'])) {
            foreach ($blocks as $id=>$block) {
                $zone = match ($block['type']) {'banner'=>'hero','links'=>'below',default=>'panel'};
                $panel['composition']['base'][$id] ??= ['zone'=>$zone];
            }
        }
        $markup = af_atf_render_header_zones($header,$panel,$modules,$family,false);
        $role = $appearance->frame ?? (isset($this->view['resolved']->frames->header) ? 'header' : null);
        return $role ? $this->frame($role,$markup) : $markup;
    }

    private function headerModule(string $type,array $block,array $header,array $family): string
    {
        $text = StudioText::raw('forum_preview_sample_message');
        $person = StudioText::raw('forum_preview_sample_person');
        switch ($type) {
            case 'banner':
                return '';
            case 'links':
                $prepared = [
                    'type'=>'links','params'=>['columns'=>2],
                    'navigation'=>array_replace($block['navigation'] ?? af_fastnews_navigation(['params'=>['columns'=>2]],$header),[
                        'enabled'=>true,'items'=>array_map(static fn(string $key): array => [
                            'active'=>true,'audience'=>'all','url'=>'#','label'=>StudioText::raw('forum_preview_'.$key),
                            'description'=>'','icon'=>'','new_tab'=>false,
                        ],['archive','events']),
                    ]),
                ];
                return af_fastnews_panel_block($prepared,$header,[],'',$family['header']['links'],$family['header']['buttons']);
            case 'news':
                $entry = ['title'=>StudioText::raw('forum_preview_events'),'id'=>'demo','params'=>['url'=>'','text'=>$text,
                    'image'=>'','date'=>'','pinned'=>false]];
                return af_fastnews_panel_news([$entry],['target'=>[],'post'=>[],'user'=>[]],true,'compact',true);
            case 'staff':
                return af_fastnews_panel_block(['type'=>'staff','params'=>['people'=>'1|'.$person.'|'.self::text('sample_role')]],
                    $header,['user'=>[1=>['username'=>$person,'avatar'=>'']]],'');
            case 'leaderboard':
                require_once AF_ADDONS.'fastnews/leaderboard-render.php';
                $settings = array_replace(['layout'=>'podium','limit'=>3,'show_period'=>false,'show_updated'=>false,
                    'show_position'=>true,'show_value'=>true,'show_name'=>true],$block['leaderboard'] ?? [],
                    ['link'=>'profile','avatar'=>'none']);
                return af_fastnews_render_leaderboard($settings,false,['updated_at'=>1738411200,
                    'rows'=>[['id'=>1,'position'=>1,'url'=>'#','name'=>$person,'value'=>24],
                        ['id'=>2,'position'=>2,'url'=>'#','name'=>self::text('sample_opponent'),'value'=>18]]]);
            case 'post':
                $prepared = ['featured'=>['layout'=>$block['featured']['layout'] ?? 'card'],
                    'params'=>['length'=>180,'award'=>'','comment'=>'']];
                return af_fastnews_featured_card($prepared,['pid'=>1,'tid'=>1,'subject'=>self::text('archive'),
                    'username'=>$person,'message'=>$text,'dateline'=>1738411200],12,true);
            case 'promo':
            case 'status':
                return af_fastnews_panel_block(['type'=>$type,'title'=>'','params'=>['url'=>'','image'=>'','fit'=>true,
                    'text'=>$text,'date'=>'','icon'=>'']],$header,[],'');
            default:
                return af_fastnews_panel_block(['type'=>'text','params'=>['welcome'=>false,'text'=>$text]],$header,[],'');
        }
    }

    /** Remove navigation, credentials and active elements before crossing into the opaque-origin frame. */
    public static function inert(string $html): string
    {
        if (!class_exists(\DOMDocument::class)) throw new DomainException('atf.preview_dom_unavailable');
        $doc = new \DOMDocument('1.0','UTF-8');
        if (!@$doc->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) throw new \DomainException('atf.preview_markup');
        $xpath = new \DOMXPath($doc);
        foreach ($xpath->query('//script|//link|//meta|//iframe|//object|//embed|//base|//template|//style|//input[@type="hidden"]') as $node) {
            $node->parentNode->removeChild($node);
        }
        foreach ($xpath->query('//*') as $element) {
            $tag = $element->tagName;
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                $value = $attribute->value;
                if (str_starts_with($name,'on') || str_ends_with($name,'-url') || str_contains($name,'post-key')
                    || in_array($name,['action','method','formaction','target','download','ping','srcdoc','srcset','poster','background'],true)) {
                    $element->removeAttributeNode($attribute);
                } elseif ($name === 'href' || $name === 'xlink:href') {
                    if ($tag === 'a') $attribute->value = '#';
                    elseif (!preg_match('/^#[a-z0-9_.-]+$/iD',$value)
                        && !($tag === 'image' && preg_match('~^data:image/(png|jpeg|webp|avif|svg\+xml);base64,[a-z0-9+/=]+$~iD',$value))) {
                        $element->removeAttributeNode($attribute);
                    }
                } elseif ($name === 'src' && !preg_match('~^data:image/(png|jpeg|webp|avif|svg\+xml);base64,[a-z0-9+/=]+$~iD',$value)) {
                    $element->removeAttributeNode($attribute);
                } elseif ($name === 'style' && preg_match('/(?:url\s*\(|@import)/i',
                    preg_replace('~url\(["\x27]?data:image/(?:png|jpeg|webp|avif|svg\+xml);base64,[a-z0-9+/=]+["\x27]?\)~i','',$value))) {
                    $element->removeAttributeNode($attribute);
                }
            }
            if (($tag === 'button' || $tag === 'input') && in_array($element->getAttribute('type'),['submit','image'],true)) {
                $element->setAttribute('type','button');
                $element->setAttribute('aria-disabled','true');
            }
        }
        $result = '';
        foreach ($doc->getElementsByTagName('body')->item(0)->childNodes as $node) $result .= $doc->saveHTML($node);
        return $result;
    }
}
