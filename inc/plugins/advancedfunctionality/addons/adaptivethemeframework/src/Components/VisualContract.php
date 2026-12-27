<?php
declare(strict_types=1);

namespace ATF\Components;

use ATF\Tokens\Resolver;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Tokens/Resolver.php';

/** Presentation-only views. Functional forms and privileged actions stay with their owners. */
final class VisualContract
{
    public const VERSION = 2;
    public const FORUM_CARD = 'atf.index.forum-card';
    public const CATEGORY = 'atf.index.category';
    public const MENU_RAIL = 'atf.menu.rail';
    public const TOPIC_CARD = 'atf.forum.topic-card';
    public const HEADER_PANEL = 'atf.header.panel';
    public const BREADCRUMBS = 'atf.thread.breadcrumbs';
    private const TAGS = ['button'=>'button', 'badge'=>'span', 'card'=>'article', 'panel'=>'section',
        'link'=>'a', 'icon'=>'span', 'avatar'=>'span', 'text'=>'span', 'input'=>'label',
        'separator'=>'div', 'progress'=>'label', 'tooltip'=>'span'];
    private const TYPES = ['button'=>'primitive', 'badge'=>'primitive', 'card'=>'composite', 'panel'=>'layout',
        'link'=>'primitive', 'icon'=>'primitive', 'avatar'=>'primitive', 'text'=>'primitive', 'input'=>'primitive',
        'separator'=>'primitive', 'progress'=>'primitive', 'tooltip'=>'primitive'];
    private const TOKEN_TYPES = ['surface'=>'color', 'text'=>'color', 'border'=>'color', 'focus'=>'color',
        'radius'=>'dimension', 'padding'=>'dimension', 'gap'=>'dimension', 'height'=>'dimension',
        'font-size'=>'dimension', 'line-height'=>'number', 'disabled-opacity'=>'number'];
    private const CONTROL_STATES = ['default','hover','active','focus','disabled','loading'];
    private const ICONS = ['info'=>'ℹ', 'search'=>'⌕', 'right'=>'→', 'check'=>'✓', 'close'=>'×'];

    private static function key(mixed $key): bool
    {
        return is_string($key) && preg_match('/^[a-z][a-z0-9_.-]{0,95}$/D', $key) === 1;
    }

    /** The slot registry is the only registry. No secondary renderer loop. */
    public static function register(array $provider, array $contract, callable $viewModel): bool
    {
        $role = $contract['role'] ?? '';
        if (!is_string($role) || !isset(self::TAGS[$role])
            || !in_array($contract['version'] ?? null, [1,self::VERSION], true)
            || ($contract['version'] === 1 && !in_array($role, ['button','badge','card','panel'], true))
            || ($contract['type'] ?? null) !== self::TYPES[$role]
            || ($contract['criticality'] ?? null) !== 'presentation'
            || !self::key($contract['id'] ?? null)
            || !is_string($provider['owner'] ?? null) || $provider['owner'] !== ($contract['owner'] ?? null)
            || !is_callable($provider['visibility'] ?? null)
            || array_diff(array_keys($provider), ['owner', 'key', 'slot', 'sortorder', 'context', 'visibility', 'assets'])) {
            return false;
        }
        foreach (['variants', 'sizes', 'states'] as $group) {
            $keys = $contract[$group] ?? null;
            if (!is_array($keys) || !array_is_list($keys) || !$keys || count($keys) > 64) {
                return false;
            }
            foreach ($keys as $key) {
                if (!self::key($key)) {
                    return false;
                }
            }
            if (count($keys) !== count(array_unique($keys))) {
                return false;
            }
        }
        $required = self::requiredStates($role, $contract['version']);
        if (array_diff($required, $contract['states'])) {
            return false;
        }
        $slots = $contract['slots'] ?? null;
        if (!is_array($slots) || !$slots || count($slots) > 32
            || ($contract['type'] === 'primitive' && array_keys($slots) !== ['label'])) {
            return false;
        }
        $mandatory = false;
        foreach ($slots as $key => $slot) {
            if (!self::key($key) || !is_array($slot) || !is_bool($slot['required'] ?? null)
                || !is_int($slot['max'] ?? null) || $slot['max'] < 1 || $slot['max'] > 32) {
                return false;
            }
            $mandatory = $mandatory || $slot['required'];
        }
        if (!$mandatory || isset(self::catalog()[$contract['id']]) || isset(self::ADAPTERS[$contract['id']])
            || ($contract['version'] === self::VERSION && !self::validatePresentation($contract))) {
            return false;
        }
        $provider['atf_visual_v1'] = $contract;
        $provider['renderer'] = static function (array $context, array $component) use ($viewModel, $contract): string {
            try {
                $html = self::render($contract, $viewModel($context, $component), $context['decoration'] ?? null);
                if (in_array($context['response'] ?? 'document',['fragment','modal'],true)) {
                    require_once dirname(__DIR__).'/Runtime/VisualAssets.php';
                    $attributes = \ATF\Runtime\VisualAssets::effectAttributes($contract['id']);
                    if ($attributes !== '') {
                        $html = preg_replace_callback('/^<[a-z]+/',static fn(array $tag): string => $tag[0].$attributes,$html,1) ?? $html;
                    }
                }
                $GLOBALS['af_atf_visual_rendered'][$component['identity']] = true;
                return $html;
            } catch (DomainException $error) {
                error_log('[ATF] invalid view '.$contract['id']);
                return '';
            }
        };
        if (!af_adaptivethemeframework_register_component($provider)) return false;
        require_once dirname(__DIR__).'/Runtime/Events.php';
        \ATF\Runtime\Events::notify('component.registered', [
            'component'=>$contract['id'],'owner'=>$provider['owner'],'contractVersion'=>$contract['version'],
        ]);
        return true;
    }

    private static function requiredStates(string $role, int $version): array
    {
        if ($version === 1) return $role === 'button' ? self::CONTROL_STATES : ['default'];
        return match ($role) {
            'button' => self::CONTROL_STATES,
            'link' => ['default','hover','active','focus','disabled'],
            'input' => ['default','focus','invalid','disabled','readonly','required'],
            'card' => ['default','hover','focus','selected','disabled'],
            'panel' => ['default','expanded','collapsed','empty','loading','error'],
            default => ['default'],
        };
    }

    private static function validatePresentation(array $contract): bool
    {
        $bindings = $contract['tokens'] ?? null;
        $schema = Resolver::core();
        if (array_diff(array_keys($contract), ['id','owner','version','role','type','criticality',
                'variants','sizes','states','slots','tokens','frameRole'])
            || !is_array($bindings) || !$bindings || !in_array($contract['frameRole'] ?? null,
            ['none','card','page','modal','avatar','separator'], true)
            || !in_array('default', $contract['variants'], true) || !in_array('default', $contract['sizes'], true)) {
            return false;
        }
        foreach ($bindings as $property=>$id) {
            if (!is_string($id) || !isset(self::TOKEN_TYPES[$property], $schema[$id]['css'])
                || isset($schema[$id]['target']) || $schema[$id]['type'] !== self::TOKEN_TYPES[$property]) return false;
            if ($property === 'disabled-opacity' && $id !== 'control.disabled-opacity') return false;
        }
        foreach ($contract['slots'] as $slot) {
            if (array_diff(array_keys($slot), ['kind','protected','required','max'])
                || !in_array($slot['kind'] ?? 'text', ['text','actions'], true)
                || (isset($slot['protected']) && !is_bool($slot['protected']))
                || (($slot['kind'] ?? 'text') === 'actions' && empty($slot['protected']))) return false;
        }
        return true;
    }

    public static function tokenCss(array $catalog, string $root): string
    {
        $schema = Resolver::core();
        $css = '';
        ksort($catalog, SORT_STRING);
        foreach ($catalog as $entry) {
            $contract = $entry['contract'];
            if (!$entry['active'] || $contract['version'] !== self::VERSION
                || $contract['criticality'] !== 'presentation' || !self::validatePresentation($contract)) continue;
            $tokens = $contract['tokens'];
            ksort($tokens, SORT_STRING);
            $css .= $root.' [data-atf-component="'.$contract['id'].'"]{';
            foreach ($tokens as $property=>$id) $css .= '--atf-role-'.$property.':var('.$schema[$id]['css'].');';
            $css .= "}\n";
        }
        return $css;
    }

    /** Native surfaces keep their real rendering entry points. Metadata lives in owner::key. */
    private const ADAPTERS = [
        self::FORUM_CARD=>['adaptivethemeframework','card','index.php',[], 'af_adaptivethemeframework_prepare_index_forumbits','forum'],
        self::CATEGORY=>['adaptivethemeframework','panel','index.php',[], 'af_adaptivethemeframework_decorate_index','category'],
        self::MENU_RAIL=>['advancedmenu','panel','index.php',[], 'af_advancedmenu_render_frontend_nav','rail'],
        self::TOPIC_CARD=>['adaptivethemeframework','card','forumdisplay.php',[], 'af_adaptivethemeframework_mark_page','card'],
        self::HEADER_PANEL=>['fastnews','panel','index.php',[], 'af_atf_render_header_zones','header'],
        'atf.thread.editor'=>['adaptivethemeframework','panel','showthread.php',['toolbar','editor','actions'],
            'af_adaptivethemeframework_mark_page','editor'],
        'atf.index.statistics'=>['adaptivethemeframework','panel','index.php',['stats','recent','online'],
            'af_atf_render_index_statistics','statistics'],
        self::BREADCRUMBS=>['adaptivethemeframework','panel','showthread.php',[], 'af_adaptivethemeframework_mark_page','breadcrumbs'],
        'mybb.profile.fields'=>['mybb','panel','member.php',['fields'], 'af_adaptivethemeframework_render_profile_main'],
        'mybb.pm.navigation'=>['mybb','panel','private.php',['folders','management'], 'af_adaptivethemeframework_render_pm_navigation'],
        'mybb.userlist.card'=>['advancedaccountswitcher','card','userlist.php',['avatar','identity','metadata'],
            'af_adaptivethemeframework_render_userlist'],
        'atf.postbit.composition'=>['adaptivethemeframework','card','showthread.php',['frame','portrait','signature','actions','meta'],
            'af_adaptivethemeframework_compose_postbit','postbit'],
        'atf.menu.navigation'=>['advancedmenu','panel','index.php',['rail','drawer'], 'af_advancedmenu_render_frontend_nav'],
        'atf.fastnews.block'=>['fastnews','panel','index.php',['content'], 'af_fastnews_build_block'],
        'atf.kb.page'=>['knowledgebase','panel','kb.php',['content'], 'af_kb_render_fullpage'],
        'atf.kb.catalog.surface'=>['knowledgebase','panel','kb.php',[], 'af_character_catalog_render'],
        'atf.kb.catalog.toolbar'=>['knowledgebase','panel','kb.php',[], 'af_character_catalog_render'],
        'atf.kb.catalog.filter-panel'=>['knowledgebase','panel','kb.php',[], 'af_character_catalog_render'],
        'atf.kb.catalog.grid'=>['knowledgebase','panel','kb.php',[], 'af_character_catalog_render_results'],
        'atf.kb.catalog.card'=>['knowledgebase','card','kb.php',[], 'af_character_catalog_render_card'],
        'atf.kb.catalog.media'=>['knowledgebase','panel','kb.php',[], 'af_character_catalog_render_card'],
        'atf.kb.catalog.content'=>['knowledgebase','panel','kb.php',[], 'af_character_catalog_render_card'],
        'atf.kb.catalog.status'=>['knowledgebase','badge','kb.php',[], 'af_character_catalog_render_card'],
        'atf.kb.catalog.chips'=>['knowledgebase','panel','kb.php',[], 'af_character_catalog_render_card'],
        'atf.kb.catalog.footer'=>['knowledgebase','panel','kb.php',[], 'af_character_catalog_render_card'],
        'atf.kb.catalog.primary-action'=>['knowledgebase','button','kb.php',[], 'af_character_catalog_render_card'],
        'atf.kb.catalog.pagination'=>['knowledgebase','panel','kb.php',[], 'af_character_catalog_render_results'],
        'atf.kb.catalog.empty-state'=>['knowledgebase','panel','kb.php',[], 'af_character_catalog_render_results'],
        'atf.wanted.catalog.surface'=>['advancedwanted','panel','wanted.php',[], 'af_character_catalog_render'],
        'atf.wanted.catalog.toolbar'=>['advancedwanted','panel','wanted.php',[], 'af_character_catalog_render'],
        'atf.wanted.catalog.filter-panel'=>['advancedwanted','panel','wanted.php',[], 'af_character_catalog_render'],
        'atf.wanted.catalog.grid'=>['advancedwanted','panel','wanted.php',[], 'af_character_catalog_render_results'],
        'atf.wanted.catalog.card'=>['advancedwanted','card','wanted.php',[], 'af_character_catalog_render_card'],
        'atf.wanted.catalog.media'=>['advancedwanted','panel','wanted.php',[], 'af_character_catalog_render_card'],
        'atf.wanted.catalog.content'=>['advancedwanted','panel','wanted.php',[], 'af_character_catalog_render_card'],
        'atf.wanted.catalog.status'=>['advancedwanted','badge','wanted.php',[], 'af_character_catalog_render_card'],
        'atf.wanted.catalog.chips'=>['advancedwanted','panel','wanted.php',[], 'af_character_catalog_render_card'],
        'atf.wanted.catalog.footer'=>['advancedwanted','panel','wanted.php',[], 'af_character_catalog_render_card'],
        'atf.wanted.catalog.primary-action'=>['advancedwanted','button','wanted.php',[], 'af_character_catalog_render_card'],
        'atf.wanted.catalog.pagination'=>['advancedwanted','panel','wanted.php',[], 'af_character_catalog_render_results'],
        'atf.wanted.catalog.empty-state'=>['advancedwanted','panel','wanted.php',[], 'af_character_catalog_render_results'],
        'atf.rules.shell'=>['advancedrules','panel','misc.php?action=advancedrules',[], 'af_advancedrules_render'],
        'atf.rules.header'=>['advancedrules','panel','misc.php?action=advancedrules',[], 'af_advancedrules_render'],
        'atf.rules.navigation'=>['advancedrules','panel','misc.php?action=advancedrules',[], 'af_advancedrules_render'],
        'atf.rules.sidebar'=>['advancedrules','panel','misc.php?action=advancedrules',[], 'af_advancedrules_render', 'card'],
        'atf.rules.search'=>['advancedrules','input','misc.php?action=advancedrules',[], 'af_advancedrules_render'],
        'atf.rules.section'=>['advancedrules','panel','misc.php?action=advancedrules',[], 'af_advancedrules_render', 'card'],
        'atf.rules.rule'=>['advancedrules','card','misc.php?action=advancedrules',[], 'af_advancedrules_render', 'card'],
        'atf.rules.question'=>['advancedrules','card','misc.php?action=advancedrules',[], 'af_advancedrules_render', 'card'],
        'atf.rules.answer'=>['advancedrules','panel','misc.php?action=advancedrules',[], 'af_advancedrules_render'],
        'atf.rules.empty'=>['advancedrules','text','misc.php?action=advancedrules',[], 'af_advancedrules_render'],
        'atf.achron.timeline'=>['advancedchronology','panel','chronology.php',[], 'af_achron_timeline'],
        'atf.achron.timeline-group'=>['advancedchronology','panel','chronology.php',[], 'af_achron_timeline'],
        'atf.achron.episode-card'=>['advancedchronology','card','chronology.php',[], 'af_achron_card', 'card'],
        'atf.achron.episode-status'=>['advancedchronology','badge','chronology.php',[], 'af_achron_status_chip'],
        'atf.achron.participant-row'=>['advancedchronology','panel','episodechecker.php',[], 'af_achron_queue'],
        'atf.achron.turn-indicator'=>['advancedchronology','badge','episodechecker.php',[], 'af_achron_queue'],
        'atf.achron.checker-summary'=>['advancedchronology','panel','episodechecker.php',[], 'af_achron_checker_view'],
        'atf.achron.filter-panel'=>['advancedchronology','panel','chronology.php',[], 'af_achron_timeline'],
        'atf.achron.date-navigation'=>['advancedchronology','panel','chronology.php',[], 'af_achron_timeline', 'navigation'],
        'atf.achron.episode-information'=>['advancedchronology','panel','showthread.php',[], 'af_achron_render_panel', 'card'],
        'atf.shop.page'=>['advancedshop','panel','shop.php',['content'], 'af_advancedshop_render_shop_page'],
        'atf.inventory.page'=>['advancedinventory','panel','inventory.php',['content'], 'af_advancedinventory_render_inventory'],
        'atf.charactersheet.application'=>['charactersheets','panel','charactersheets.php',['content'], 'af_charactersheets_build_application_content_html'],
        'atf.charactersheet.page'=>['charactersheets','panel','charactersheets.php',['content'], 'af_charactersheets_render_sheet_page'],
        'atf.acs.combat-result'=>['advancedcombatsystem','panel','showthread.php',['result'], 'AF_ACS_CombatCard::render'],
        'atf.acs.thread'=>['advancedcombatsystem','panel','showthread.php',['content'], 'af_advancedcombatsystem_thread_session_link'],
        'atf.appearance.postbit'=>['advancedappearance','card','showthread.php',['identity','content','actions'], 'af_aa_render_page_css'],
        'atf.appearance.profile'=>['advancedappearance','panel','member.php',['identity','content','actions'], 'af_aa_render_page_css'],
        'atf.appearance.thread'=>['advancedappearance','panel','showthread.php',['content'], 'af_aa_render_thread_runtime_css'],
        'atf.modal.host'=>['adaptivethemeframework','panel','modal',['content'], 'af_adaptivethemeframework_render_footer'],
    ];

    /** Shared declarations available in ACP and to the closed compiler. */
    public static function registerStudio(): void
    {
        self::registerNativeSurfaces();
        foreach (array_keys(self::TAGS) as $role) {
            $id = 'atf.studio.'.$role;
            $provider = ['owner'=>AF_ADAPTIVETHEMEFRAMEWORK_ID, 'key'=>$id, 'slot'=>'studio.preview',
                'context'=>['component'=>$id, 'response'=>['document','fragment']],
                'visibility'=>static fn(): bool => defined('IN_ADMINCP') && \ATF\Application\StudioV1::allowed('preview')];
            $contract = self::studioContract($id, $role, $provider['owner']);
            self::register($provider, $contract, static fn(array $context): array => self::studioModel($role, $context));
        }
    }

    /** ACP entry points can run before the normal addon bootstrap. */
    public static function loadStudioOwners(): void
    {
        if (!defined('IN_ADMINCP')) return;
        $owners = array_unique(array_column(self::ADAPTERS, 0));
        foreach ($owners as $owner) {
            if ($owner === 'mybb' || $owner === AF_ADAPTIVETHEMEFRAMEWORK_ID
                || !af_adaptivethemeframework_owner_is_enabled($owner)) continue;
            $bootstrap = af_get_addon_bootstrap_path($owner);
            if (!$bootstrap || !is_file($bootstrap)) continue;
            try {
                require_once $bootstrap;
                if ($owner === 'fastnews') {
                    // Register the header contract before Preview snapshots the component catalog.
                    require_once dirname(__DIR__, 2).'/header-zones.php';
                } elseif ($owner === 'advancedcombatsystem') {
                    // The public combat renderer is loaded lazily by its route.
                    require_once dirname($bootstrap).'/modules/Presentation/CombatCard.php';
                }
            } catch (\Throwable $error) {
                error_log('[ATF] preview owner '.$owner.' '.$error::class.' '.basename($error->getFile()).':'.$error->getLine());
            }
        }
        self::registerNativeSurfaces();
    }

    private static function registerNativeSurfaces(): void
    {
        foreach (self::ADAPTERS as $id=>$adapter) {
            [$owner,$role,$route,$names,$source] = $adapter;
            $presentation = $adapter[5] ?? null;
            $contract = ['id'=>$id, 'owner'=>$owner, 'version'=>self::VERSION, 'role'=>$role,
                'type'=>self::TYPES[$role], 'criticality'=>'protected', 'frameRole'=>'none',
                'variants'=>['default'], 'sizes'=>['default'], 'states'=>['default'], 'tokens'=>[],
                'slots'=>array_fill_keys($names, ['required'=>true,'max'=>1,'protected'=>true,'kind'=>'native'])];
            if (str_contains($id, '.catalog.')) {
                $contract['frameRole'] = match (substr($id, strrpos($id, '.') + 1)) {
                    'surface' => 'page', 'card' => 'card', 'footer' => 'separator', default => 'none',
                };
            }
            if ($presentation !== null) {
                // Only the outer presentation is editable. MyBB owns the entire inner structure.
                $contract['type'] = 'primitive';
                $contract['criticality'] = 'presentation';
                $contract['states'] = ['default','hover','focus-visible'];
                $contract['tokens'] = ['surface'=>'color.surface-raised','border'=>'color.border'];
                if (in_array($presentation,['forum','card','postbit'],true)) $contract['tokens']['text'] = 'color.text';
                foreach (self::nativeNumbers($id) ?? [] as $property) {
                    [$role,$token] = match ($property) {
                        'radius'=>['radius','card.radius'], 'padding'=>['padding','space.3'],
                        'fontSize'=>['font-size','font-size.md'], default=>[null,null],
                    };
                    if ($role !== null) $contract['tokens'][$role] = $token;
                }
            }
            af_adaptivethemeframework_register_component(['owner'=>$owner,'key'=>$id,'slot'=>'studio.preview',
                'native_source'=>$source,'visibility'=>false,'atf_visual_v1'=>$contract,'route'=>$route]);
        }
    }

    private static function studioContract(string $id, string $role, string $owner): array
    {
        $variants = match ($role) {
            'button'=>['accent','primary','secondary','ghost','danger','icon'],
            'card'=>['accent','standard','interactive','selected','featured'],
            'panel'=>['standard','ornate','compact'],
            'input'=>['standard','search','compact'],
            'badge'=>['neutral','accent','success','warning','danger'],
            'avatar'=>['square','rounded','circle'],
            'separator'=>['plain','ornamental','section'],
            default=>[],
        };
        $slots = match ($role) {
            'card'=>array_fill_keys(['title','description','meta'], ['required'=>true,'max'=>1])
                + ['actions'=>['required'=>false,'max'=>3,'kind'=>'actions','protected'=>true]],
            'panel'=>['title'=>['required'=>true,'max'=>1], 'content'=>['required'=>true,'max'=>8]],
            default=>['label'=>['required'=>true,'max'=>1]],
        };
        $tokens = ['surface'=>'color.surface-raised','text'=>'color.text','border'=>'color.border','focus'=>'color.accent',
            'radius'=>'card.radius','padding'=>'space.3','gap'=>'component.gap','font-size'=>'font-size.md',
            'line-height'=>'typography.line-height','disabled-opacity'=>'control.disabled-opacity'];
        if ($role === 'button') $tokens = ['surface'=>'button.surface','text'=>'button.text','radius'=>'button.radius',
            'padding'=>'control.padding-inline','height'=>'control.height'] + $tokens;
        return ['id'=>$id,'owner'=>$owner,'version'=>self::VERSION,'role'=>$role,'type'=>self::TYPES[$role],
            'criticality'=>'presentation','frameRole'=>match ($role) {
                'card'=>'card','avatar'=>'avatar','separator'=>'separator',default=>'none',
            }, 'variants'=>array_merge(['default'], $variants),'sizes'=>['default','compact','wide'],
            'states'=>array_values(array_unique(array_merge(self::requiredStates($role, self::VERSION), self::CONTROL_STATES))),
            'slots'=>$slots, 'tokens'=>$tokens];
    }

    private static function studioModel(string $role, array $context): array
    {
        global $lang;
        $label = static fn(string $key): string => (string)$lang->{'atf_studio_component_'.$key};
        $slots = match ($role) {
            'card'=>['title'=>[$label('forum')], 'description'=>[$label('discussion')], 'meta'=>[$label('topics')],
                'actions'=>[['label'=>$label('open'),'url'=>'forumdisplay.php']]],
            'panel'=>['title'=>[$label('forum')], 'content'=>[$label('discussion'),
                ['previewComponent'=>'atf.studio.card'], ['previewComponent'=>'atf.studio.button']]],
            default=>['label'=>[$label($role)]],
        };
        return ['slots'=>$slots, 'variant'=>$context['variant'] ?? 'default',
            'size'=>$context['size'] ?? 'default','states'=>array_values(array_filter([$context['state'] ?? 'default',$context['secondary'] ?? ''])),
            'data'=>match ($role) {
                'link'=>['url'=>'index.php'], 'progress'=>['value'=>60,'max'=>100],
                'icon'=>['symbol'=>'info'], 'avatar'=>['initials'=>'AT'],
                'input'=>['value'=>'ATF','error'=>$label('invalid')], 'tooltip'=>['description'=>$label('discussion')],
                default=>[],
            }];
    }

    public static function nativePresentation(string $id): ?string
    {
        return self::ADAPTERS[$id][5] ?? null;
    }

    public static function nativeNumbers(string $id): ?array
    {
        return match (self::nativePresentation($id)) {
            'forum'=>['padding','radius','fontSize','width','minHeight'],
            'card'=>['padding','radius','fontSize','minHeight'],
            'postbit'=>['padding','radius','fontSize','width','minHeight'],
            'category'=>['padding','fontSize'],
            'editor','statistics'=>['padding','radius'],
            'rail'=>[],
            'header','breadcrumbs'=>['radius'],
            default=>null,
        };
    }

    public static function allowsNativeMaterial(string $id): bool
    {
        return in_array(self::nativePresentation($id), ['forum','card','category','postbit','editor','statistics'], true);
    }

    public static function permitsNativePresentation(string $id,string $owner,mixed $source): bool
    {
        return self::nativePresentation($id) !== null
            && self::ADAPTERS[$id][0] === $owner && self::ADAPTERS[$id][4] === $source;
    }

    public static function nativeAttributes(string $id,bool $preview): string
    {
        if (!$preview) return self::attributes($id);
        if (!defined('IN_ADMINCP') || !isset(self::ADAPTERS[$id])
            || !af_adaptivethemeframework_owner_is_enabled(self::ADAPTERS[$id][0])) return '';
        return ' data-atf-component="'.$id.'" data-atf-state="default" data-atf-size="default"';
    }

    /** Mark trusted owner-rendered opening tags. The caller supplies a fixed markup boundary. */
    public static function markNative(string $html,string $pattern,string $id,bool $preview = false): string
    {
        return (string)preg_replace_callback($pattern, static function (array $match) use ($id,$preview): string {
            if (str_contains($match[0], 'data-atf-component=')) return $match[0];
            return substr($match[0], 0, -1).self::nativeAttributes($id,$preview).'>';
        }, $html);
    }

    public static function attributes(string $id): string
    {
        if (!isset(self::ADAPTERS[$id]) || !af_atf_visual_api_enabled()) return '';
        $owner = self::ADAPTERS[$id][0];
        if ($id !== 'atf.modal.host' && af_adaptivethemeframework_owner_is_enabled($owner)) {
            $GLOBALS['af_atf_visual_native_rendered'][$id] = $owner;
        }
        return ' data-atf-component="'.$id.'" data-atf-state="default" data-atf-size="default"';
    }

    public static function catalog(): array
    {
        $catalog = [];
        foreach ($GLOBALS['af_adaptivethemeframework_components'] ?? [] as $identity => $component) {
            $contract = $component['atf_visual_v1'] ?? null;
            if (is_array($contract)) {
                $catalog[$contract['id']] = ['identity' => $identity, 'contract' => $contract,
                    'active' => af_adaptivethemeframework_owner_is_enabled($component['owner']),
                    'slot'=>$component['slot'], 'route'=>$component['route'] ?? null,
                    'responseModes'=>isset($component['native_source']) ? [] : ['document','fragment','modal'],
                    'source'=>$component['native_source'] ?? null,
                    'nativeTag'=>isset($component['native_source']) ? null : self::TAGS[$contract['role']],
                    'assetPolicy'=>is_callable($component['assets'] ?? null) ? 'owner' : 'shared',
                    'preview'=>!isset($component['native_source']) && $component['slot'] === 'studio.preview'];
            }
        }
        return $catalog;
    }

    /** Use the same eligibility and callback as the slot renderer for full and fragment responses. */
    public static function instance(string $id, array $context): string
    {
        $entry = self::catalog()[$id] ?? null;
        if (empty($entry['active']) || !in_array($context['response'] ?? 'document', $entry['responseModes'], true)) return '';
        $context += ['response'=>'document'];
        $context['component'] = $id;
        $providers = af_adaptivethemeframework_components_for_slot($entry['slot'], $context);
        $provider = $providers[$entry['identity']] ?? null;
        return $provider ? af_adaptivethemeframework_render_component($provider, $context) : '';
    }

    public static function preview(string $id, string $variant, string $size, string $state, string $response = 'document', string $secondary = '', mixed $decoration = null): string
    {
        if (!defined('IN_ADMINCP') || !\ATF\Application\StudioV1::allowed('preview')
            || empty(self::catalog()[$id]['preview'])) return '';
        $context = compact('variant','size','state','response','secondary');
        if ($decoration !== null) $context['decoration'] = $decoration;
        return self::instance($id, $context);
    }

    private static function render(array $contract, mixed $model, mixed $decoration = null): string
    {
        if (!is_array($model) || !is_array($model['slots'] ?? null)
            || array_diff_key($model['slots'], $contract['slots'])
            || ($contract['version'] === self::VERSION && !is_array($model['data'] ?? []))) {
            throw new DomainException('atf.invalid_model');
        }
        $variant = $model['variant'] ?? $contract['variants'][0];
        $size = $model['size'] ?? $contract['sizes'][0];
        $states = $model['states'] ?? ['default'];
        if (!in_array($variant, $contract['variants'], true) || !in_array($size, $contract['sizes'], true)
            || !is_array($states) || !array_is_list($states) || count($states) > 64) {
            throw new DomainException('atf.invalid_variant');
        }
        foreach ($states as $state) {
            if (!in_array($state, $contract['states'], true)) {
                throw new DomainException('atf.invalid_state');
            }
        }
        $modern = $contract['version'] === self::VERSION;
        if ($modern) $states = array_values(array_intersect($contract['states'], $states ?: ['default']));
        $disabled = in_array('disabled', $states, true) || in_array('loading', $states, true);
        if ($disabled) $states = array_values(array_diff($states, ['hover','active']));
        $content = $labels = '';
        $slotHtml = [];
        foreach ($contract['slots'] as $key => $slot) {
            $items = $model['slots'][$key] ?? [];
            if (!is_array($items) || !array_is_list($items) || count($items) > $slot['max']
                || ($slot['required'] && !$items)) {
                throw new DomainException('atf.slot_bounds');
            }
            $body = '';
            foreach ($items as $item) {
                if ($modern && ($slot['kind'] ?? 'text') === 'actions') {
                    if (!is_array($item) || array_diff(array_keys($item), ['label','url'])) {
                        throw new DomainException('atf.invalid_action_view');
                    }
                    $label = self::text($item['label'] ?? null);
                    $body .= $disabled ? '<span aria-disabled="true">'.$label.'</span>'
                        : '<a href="'.self::localUrl($item['url'] ?? null).'">'.$label.'</a>';
                } elseif ($contract['id'] === 'atf.studio.panel' && $key === 'content' && is_array($item)
                    && in_array($item['previewComponent'] ?? '',['atf.studio.card','atf.studio.button'],true)) {
                    $body .= self::preview($item['previewComponent'],'default','default',$disabled ? 'disabled' : 'default');
                } else {
                    $text = self::text($item);
                    $body .= $text;
                    if (!$modern) $content .= '<span data-atf-slot="'.$key.'">'.$text.'</span>';
                }
            }
            if (!$modern || !$items) continue;
            $slotTag = match ($key) {'title'=>'h3','description'=>'p','actions'=>'div','content'=>'div',default=>'span'};
            $slotHtml[$key] = '<'.$slotTag.' data-atf-slot="'.$key.'"'.(!empty($slot['protected']) ? ' data-atf-slot-protected' : '')
                .'>'.$body.'</'.$slotTag.'>';
            $content .= $slotHtml[$key];
            if ($key === 'label') $labels = $body;
        }

        $role = $contract['role'];
        $tag = self::TAGS[$role];
        if (!$modern && $role === 'panel') $tag = 'div';
        $attrs = $tag === 'button' ? ' type="button"'.($disabled ? ' disabled' : '') : '';
        if (in_array('loading', $states, true)) $attrs .= ' aria-busy="true"';
        if ($modern) {
            $data = $model['data'] ?? [];
            $fields = match ($role) {
                'link'=>['url'], 'input'=>['value','error'], 'icon'=>['symbol'], 'avatar'=>['initials','image'],
                'progress'=>['value','max'], 'tooltip'=>['description'], default=>[],
            };
            if (array_diff(array_keys($data), $fields)) throw new DomainException('atf.invalid_model_data');
            $attrs .= ' data-atf-visual-version="'.self::VERSION.'"'
                .($contract['frameRole'] === 'none' ? '' : ' data-atf-frame-role="'.$contract['frameRole'].'"');
            if ($role === 'link') {
                $href = self::localUrl($data['url'] ?? null);
                $attrs .= $disabled ? ' aria-disabled="true" role="link"' : ' href="'.$href.'"';
            } elseif ($role === 'input') {
                $value = $data['value'] ?? '';
                if (!is_string($value) || strlen($value) > 4096) throw new DomainException('atf.input_view');
                $attrsInput = $disabled ? ' disabled' : '';
                foreach (['readonly','required'] as $flag) if (in_array($flag, $states, true)) $attrsInput .= ' '.$flag;
                $invalid = in_array('invalid', $states, true);
                $error = $invalid ? self::text($data['error'] ?? null) : '';
                $content .= '<input type="'.($variant === 'search' ? 'search' : 'text').'" value="'.htmlspecialchars_uni($value).'"'
                    .$attrsInput.($invalid ? ' aria-invalid="true"' : '').'>';
                if ($invalid) $content .= '<span data-atf-slot-protected>'.$error.'</span>';
            } elseif ($role === 'progress') {
                $value = $data['value'] ?? null;
                $max = $data['max'] ?? null;
                if (!is_int($value) || !is_int($max) || $max < 1 || $max > 1000000 || $value < 0 || $value > $max) {
                    throw new DomainException('atf.progress_view');
                }
                $content .= '<progress max="'.$max.'" value="'.$value.'">'.$value.' / '.$max.'</progress>';
            } elseif ($role === 'icon' || $role === 'avatar') {
                $symbol = $data['symbol'] ?? null;
                $glyph = $role === 'icon' ? (is_string($symbol) ? (self::ICONS[$symbol] ?? null) : null)
                    : ($data['initials'] ?? null);
                if (!is_string($glyph) || strlen($glyph) > 32) throw new DomainException('atf.symbol_view');
                $attrs .= ' role="img" aria-label="'.$labels.'"';
                $content = '<span aria-hidden="true">'.self::text($glyph).'</span>';
                if ($role === 'avatar' && isset($data['image'])) {
                    $image = $data['image'];
                    if (!is_string($image) || strlen($image) > 512
                        || !preg_match('~^(?:images|uploads/avatars)/(?:[a-z0-9_-]+/)*[a-z0-9_-]+\.(?:png|jpe?g|webp|gif)$~iD', $image)) {
                        throw new DomainException('atf.avatar_view');
                    }
                    $content = '<img src="'.htmlspecialchars_uni($image).'" alt="" loading="lazy">';
                }
            } elseif ($role === 'separator') {
                $attrs .= ' role="separator" aria-label="'.$labels.'"';
                $content = '';
            } elseif ($role === 'tooltip') {
                $description = self::text($data['description'] ?? null);
                $attrs .= ' tabindex="0" aria-label="'.$labels.'" aria-description="'.$description.'"';
                $content .= '<span data-atf-description>'.$description.'</span>';
            } elseif ($role === 'panel' && (in_array('collapsed', $states, true) || in_array('expanded', $states, true))) {
                $tag = 'details';
                if (!in_array('collapsed', $states, true)) $attrs .= ' open';
                $content = preg_replace('/<h3([^>]*)>(.*?)<\/h3>/s', '<summary$1>$2</summary>', $content, 1);
            }
            if (in_array('loading', $states, true)) $attrs .= ' data-atf-effect="loading"';
            if ($disabled && in_array($role, ['card','panel'], true)) $attrs .= ' aria-disabled="true"';
        }
        if ($decoration !== null) {
            require_once __DIR__.'/DecorMarkup.php';
            DecorMarkup::validate($contract['id'], $decoration, self::catalog());
            $content = DecorMarkup::render($decoration, $slotHtml);
        }
        return '<'.$tag.$attrs.' class="atf-'.$role.' atf-'.$role.'--'.$variant.'" data-atf-component="'
            .$contract['id'].'" data-atf-size="'.$size.'" data-atf-state="'.implode(' ', $states).'">'
            .$content.'</'.$tag.'>';
    }

    private static function text(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '' || strlen($value) > 16384) {
            throw new DomainException('atf.invalid_text');
        }
        return htmlspecialchars_uni($value);
    }

    private static function localUrl(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 1024
            || !preg_match('~^[a-z][a-z0-9_-]*\.php(?:\?[a-z0-9_=&.%+/-]+)?(?:#[a-z0-9_-]+)?$~iD', $value)) {
            throw new DomainException('atf.link_view');
        }
        return htmlspecialchars_uni($value);
    }
}
