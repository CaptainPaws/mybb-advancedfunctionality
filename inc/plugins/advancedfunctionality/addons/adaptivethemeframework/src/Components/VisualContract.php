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
                $html = self::render($contract, $viewModel($context, $component));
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
        'mybb.profile.fields'=>['mybb','panel','member.php',['fields'], 'af_adaptivethemeframework_render_profile_main'],
        'mybb.pm.navigation'=>['mybb','panel','private.php',['folders','management'], 'af_adaptivethemeframework_render_pm_navigation'],
        'mybb.userlist.card'=>['advancedaccountswitcher','card','userlist.php',['avatar','identity','metadata'],
            'af_adaptivethemeframework_render_userlist'],
        'atf.appearance.postbit'=>['advancedappearance','card','showthread.php',['identity','content','actions'], 'af_aa_render_page_css'],
        'atf.appearance.profile'=>['advancedappearance','panel','member.php',['identity','content','actions'], 'af_aa_render_page_css'],
        'atf.appearance.thread'=>['advancedappearance','panel','showthread.php',['content'], 'af_aa_render_thread_runtime_css'],
        'atf.modal.dialog'=>['adaptivethemeframework','panel','*',['content','actions'], 'assets/adaptivethemeframework.modals.js'],
        'atf.modal.host'=>['adaptivethemeframework','panel','modal',['content'], 'af_adaptivethemeframework_render_footer'],
    ];

    /** Existing renderer, owned class, response contexts and protected content per surface. */
    private const SURFACES = [
        'mybb.index' => ['mybb','panel','index.php','templates/index.html','atf-index',['forums'],['document']],
        'mybb.forum.category' => ['mybb','panel','index.php / forumdisplay.php','templates/forumbit_depth1_cat.html','atf-forum-category',['forums'],['document']],
        'mybb.forum.card' => ['mybb','card','index.php / forumdisplay.php','templates/forumbit_depth2_forum.html','atf-forum-card',['forum','lastpost'],['document']],
        'mybb.forum.topics' => ['mybb','panel','forumdisplay.php','templates/forumdisplay.html','atf-forumdisplay',['topics','controls'],['document']],
        'mybb.topic.card' => ['mybb','card','forumdisplay.php','templates/forumdisplay_thread.html','atf-topic-card',['topic','moderation'],['document']],
        'mybb.thread' => ['mybb','panel','showthread.php','templates/showthread.html','atf-thread',['posts','actions'],['document']],
        'mybb.thread.first-post' => ['mybb','card','showthread.php','templates/postbit_structured_first.html','atf-structured-first',['message','moderation'],['document']],
        'mybb.postbit' => ['mybb','card','showthread.php','templates/postbit_classic.html','atf-post',['author','message','actions'],['document','fragment']],
        'mybb.postbit.signature' => ['mybb','panel','showthread.php','postbit-signature.php','atf-post__signature-spoiler',['disclosure','signature'],['document','fragment']],
        'mybb.postbit.avatar' => ['mybb','avatar','showthread.php / private.php','templates/postbit_classic.html','atf-post__primary-avatar',['portrait'],['document','fragment']],
        'mybb.profile.tab' => ['advancedprofileui','panel','member.php','adaptivethemeframework/templates/member_profile.html','atf-profile__panel',['tabs','content'],['document']],
        'mybb.profile' => ['mybb','panel','member.php','templates/member_profile.html','atf-profile',['identity','actions'],['document']],
        'mybb.usercp' => ['mybb','panel','usercp.php','templates/usercp.html','atf-ucp',['forms'],['document']],
        'mybb.modcp' => ['mybb','panel','modcp.php','templates/modcp.html','atf-modcp',['moderation'],['document']],
        'mybb.pm' => ['mybb','panel','private.php','templates/private.html','atf-pm',['messages','actions'],['document']],
        'mybb.members' => ['mybb','panel','memberlist.php','templates/memberlist.html','atf-userlist',['members'],['document']],
        'mybb.search' => ['mybb','panel','search.php','templates/search.html','atf-search',['search','results'],['document']],
        'mybb.search.result' => ['mybb','card','search.php','templates/search_results_threads_thread.html','atf-search-result',['result','moderation'],['document']],
        'mybb.forum.status' => ['mybb','badge','index.php / forumdisplay.php','templates/forumbit_depth2_forum.html','atf-forum-card__status',['status'],['document']],
        'mybb.compose.field' => ['mybb','input','newthread.php / newreply.php / editpost.php','templates/newreply.html','atf-compose__field',['label','field'],['document']],
        'mybb.compose' => ['mybb','panel','newthread.php / newreply.php / editpost.php','templates/newreply.html','atf-compose',['editor','submit'],['document']],
        'atf.menu' => ['advancedmenu','panel','*','advancedmenu.php','af-am-rail',['links','account'],['document']],
        'atf.menu.drawer' => ['advancedmenu','panel','*','advancedmenu.php','af-am-drawer',['links','account'],['document','modal']],
        'atf.editor' => ['advancededitor','panel','newthread.php / newreply.php / editpost.php / showthread.php','shell.php','af-ae-shell',['input','toolbar'],['document','fragment']],
        'atf.messenger.dialog' => ['advancedmessenger','card','private.php','view.php','am-dialog',['message','conversation'],['document']],
        'atf.messenger.modal' => ['advancedmessenger','panel','private.php','advancedmessenger.php','am-tool-dialog',['messages','actions'],['document','modal']],
        'atf.balance' => ['balance','panel','showthread.php','templates/postbit_balance.html','af-cs-postbit-stats',['balance','statistics'],['document','fragment']],
        'atf.alerts' => ['advancedalertsandmentions','panel','*','templates/advancedalertsandmentions.html','af-aam-modal',['alerts','actions'],['document','modal']],
        'atf.shop' => ['advancedshop','panel','shop.php','templates/advancedshop_shop.html','af-shop-wrap',['items','controls'],['document']],
        'atf.shop.categories' => ['advancedshop','panel','shop.php','templates/advancedshop_shop.html','af-shop-cats',['filters'],['document']],
        'atf.shop.button' => ['advancedshop','button','shop.php','templates/advancedshop_shop.html','af-shop-btn',['action'],['document']],
        'atf.shop.item-slot' => ['advancedshop','button','shop.php','templates/advancedshop_product_card.html','af-shop-card__media',['item-image'],['document'],'atf.studio.item-slot'],
        'atf.shop.product' => ['advancedshop','card','shop.php','templates/advancedshop_product_card.html','af-shop-card',['price','purchase'],['document']],
        'atf.inventory' => ['advancedinventory','panel','inventory.php / showthread.php','templates/advancedinventory_inventory_inner.html','af-inv-page',['inventory','actions'],['document','fragment','modal']],
        'atf.inventory.item' => ['advancedinventory','button','inventory.php / showthread.php / charactersheets.php','advancedinventory.php','af-inv-slot',['item','selection'],['document','fragment','modal'],'atf.studio.item-slot'],
        'atf.sheet' => ['charactersheets','panel','charactersheets.php / showthread.php','modules/render.php','af-cs-page',['sheet','actions'],['document','fragment','modal']],
        'atf.sheet.statistics' => ['charactersheets','panel','charactersheets.php / showthread.php','templates/blocks/arpg_stats_panel.html','af-cs-arpg-panel--stats',['statistics'],['document','fragment','modal']],
        'atf.sheet.meter' => ['charactersheets','progress','charactersheets.php / showthread.php','modules/render.php','af-cs-progress',['value'],['document','fragment','modal']],
        'atf.sheet.character' => ['charactersheets','card','charactersheets.php','templates/charactersheets_catalog_card.html','af-cs-catalog-card',['identity','sheet'],['document']],
        'atf.combat.character' => ['advancedcombatsystem','card','showthread.php','modules/Presentation/ThreadPanel.php','af-acs-combat-bar__character',['identity','vitals'],['document','fragment']],
        'atf.combat.status' => ['advancedcombatsystem','badge','showthread.php','modules/Presentation/ThreadPanel.php','af-acs-combat-bar__status',['status'],['document','fragment']],
        'atf.combat.meter' => ['advancedcombatsystem','progress','showthread.php','modules/Presentation/ThreadPanel.php','af-acs-combat-bar__meter',['value'],['document','fragment']],
        'atf.combat' => ['advancedcombatsystem','panel','showthread.php','modules/Presentation/ThreadPanel.php','af-acs-combat-bar',['state','actions'],['document','fragment']],
        'atf.gallery.image' => ['advancedgallery','card','gallery.php','templates/advancedgallery.html','ag-tile',['media','actions'],['document']],
        'atf.gallery.album' => ['advancedgallery','card','gallery.php','templates/advancedgallery.html','ag-album-tile',['album','actions'],['document']],
        'atf.knowledgebase.table' => ['knowledgebase','panel','kb.php / misc.php / characters.php','knowledgebase.php','af-kb-table-wrap',['table'],['document']],
        'atf.knowledgebase.character' => ['knowledgebase','card','kb.php / misc.php / characters.php','templates/knowledgebase_list_character_entry.html','af-kb-char-card',['character','actions'],['document']],
        'atf.knowledgebase.tooltip' => ['knowledgebase','tooltip','*','knowledgebase.php','af-kb-chip',['label','knowledgebase'],['document','fragment']],
        'atf.wanted.detail' => ['advancedwanted','panel','wanted.php / showthread.php','advancedwanted.php','af-wanted-detail',['dossier','actions'],['document','fragment','modal']],
        'atf.wanted.card' => ['advancedwanted','card','wanted.php','advancedwanted.php','af-wanted-card',['dossier','actions'],['document']],
        'atf.header.composition' => ['fastnews','panel','*','adaptivethemeframework/header-zones.php','atf-header-zones',['hero','panel','below'],['document']],
        'atf.header.navigation' => ['fastnews','panel','*','header-panel-render.php','af-fastnews-navigation',['links','visibility'],['document']],
        'atf.header.featured' => ['fastnews','card','*','featured-game-post.php','af-fastnews-featured',['post','visibility'],['document']],
    ];

    private const SHARED_ADAPTERS = ['mybb.profile.fields','mybb.pm.navigation','mybb.userlist.card','atf.modal.dialog'];

    private const TAG_PATTERN = <<<'REGEX'
~<!--.*?-->|<(script|style|textarea|template)\b(?:[^"'<>]|"[^"]*"|'[^']*')*>.*?</\1\s*>|<[a-z][a-z0-9:-]*(?=\s|/?>)(?:[^"'<>]|"[^"]*"|'[^']*')*>~is
REGEX;

    /** Only decorate roots emitted by known owners. The bytes of slots and controls are untouched. */
    public static function markNative(string $html, string $response, ?string $id = null, bool $preview = false): string
    {
        if ($preview ? !defined('IN_ADMINCP') : (!defined('ATF_VISUAL_API_ENABLED') || ATF_VISUAL_API_ENABLED !== true)) return $html;
        $classes = [];
        foreach ($id === null ? self::SURFACES : array_intersect_key(self::SURFACES, [$id=>true]) as $key=>$surface) {
            $route = defined('THIS_SCRIPT') ? THIS_SCRIPT : '';
            if (!$preview && $id === null && $response === 'document' && $surface[2] !== '*'
                && !in_array($route,explode(' / ',$surface[2]),true)) continue;
            if (in_array($response, $surface[6], true) && af_adaptivethemeframework_owner_is_enabled($surface[0])) {
                $classes[$surface[4]] = $key;
            }
        }
        if (!$classes) return $html;
        return preg_replace_callback(self::TAG_PATTERN, static function (array $match) use ($classes,$preview,$response): string {
            $tag = $match[0];
            if (isset($match[1]) || str_starts_with($tag,'<!--')) return $tag;
            preg_match_all('~\s+([a-z_:][a-z0-9:_.-]*)(?:\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|[^\s>"\x27=]+))?~i',
                $tag,$attributes,PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
            $classList = '';
            foreach ($attributes as [, $name, $double, $single]) {
                if (strcasecmp($name,'data-atf-component') === 0) return $tag;
                if (strcasecmp($name,'class') === 0) $classList = $double ?? $single ?? '';
            }
            foreach (preg_split('/\s+/', trim($classList)) as $class) {
                if (!isset($classes[$class])) continue;
                $key = $classes[$class];
                $attributes = self::attributes($key, $preview, $response);
                return preg_replace_callback('~\s*/?>$~D', static fn(array $end): string => $attributes.$end[0], $tag, 1) ?? $tag;
            }
            return $tag;
        }, $html) ?? $html;
    }

    /** Shared declarations available in ACP and to the closed compiler. */
    public static function registerStudio(): void
    {
        foreach (self::ADAPTERS as $id=>[$owner,$role,$route,$names,$source]) {
            $shared = in_array($id,self::SHARED_ADAPTERS,true);
            $contract = ['id'=>$id, 'owner'=>$owner, 'version'=>self::VERSION, 'role'=>$role,
                'type'=>self::TYPES[$role], 'criticality'=>'protected', 'frameRole'=>'none',
                'variants'=>['default'], 'sizes'=>['default'], 'states'=>$shared ? self::nativeStates($role) : ['default'],
                'tokens'=>$shared ? self::nativeTokens($role) : [], 'slots'=>array_fill_keys($names, ['required'=>true,'max'=>1,'protected'=>true,'kind'=>'native'])];
            af_adaptivethemeframework_register_component(['owner'=>$owner,'key'=>$id,'slot'=>'studio.preview',
                'native_source'=>[self::class,'attributes'],'native_location'=>$source,
                'native_shared'=>$shared ? 'atf.studio.'.$role : null,
                'native_responses'=>str_starts_with($id,'atf.modal.') ? ['document','modal'] : ['document'],
                'visibility'=>false,'atf_visual_v1'=>$contract,'route'=>$route]);
        }

        foreach (self::SURFACES as $id=>[$owner,$role,$route,$path,$class,$names,$responses]) {
            $contract = ['id'=>$id, 'owner'=>$owner, 'version'=>self::VERSION, 'role'=>$role,
                'type'=>self::TYPES[$role], 'criticality'=>'protected', 'frameRole'=>'none',
                'variants'=>['default'], 'sizes'=>['default'], 'states'=>self::nativeStates($role),
                'tokens'=>self::nativeTokens($role),
                'slots'=>array_fill_keys($names, ['required'=>true,'max'=>1,'protected'=>true,'kind'=>'native'])];
            $directory = $owner === 'mybb' ? AF_ADAPTIVETHEMEFRAMEWORK_ID : $owner;
            $location = str_starts_with($path,AF_ADAPTIVETHEMEFRAMEWORK_ID.'/') ? $path : $directory.'/'.$path;
            af_adaptivethemeframework_register_component(['owner'=>$owner,'key'=>$id,'slot'=>'studio.preview',
                'native_source'=>[self::class,'markNative'],'native_location'=>$location,
                'native_responses'=>$responses,'native_shared'=>self::SURFACES[$id][7] ?? 'atf.studio.'.$role,
                'visibility'=>false,'atf_visual_v1'=>$contract,'route'=>$route]);
        }

        $roles = [];
        foreach (array_keys(self::TAGS) as $role) $roles['atf.studio.'.$role] = $role;
        $roles['atf.studio.item-slot'] = 'button';
        foreach ($roles as $id=>$role) {
            $provider = ['owner'=>AF_ADAPTIVETHEMEFRAMEWORK_ID, 'key'=>$id, 'slot'=>'studio.preview',
                'context'=>['component'=>$id, 'response'=>['document','fragment']],
                'visibility'=>static fn(): bool => defined('IN_ADMINCP') && \ATF\Application\StudioV1::allowed('preview')];
            $contract = self::studioContract($id, $role, $provider['owner']);
            self::register($provider, $contract, static fn(array $context): array => self::studioModel($role, $context));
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
            default=>['label'=>[$label(($context['component'] ?? '') === 'atf.studio.item-slot' ? 'item_slot' : $role)]],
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

    private static function nativeStates(string $role): array
    {
        return match ($role) {
            'button' => ['default','hover','focus','active','disabled'],
            'progress','badge','input' => ['default'],
            default => ['default','hover','focus'],
        };
    }

    private static function nativeTokens(string $role): array
    {
        $contract = self::studioContract('', $role, AF_ADAPTIVETHEMEFRAMEWORK_ID);
        return array_intersect_key($contract['tokens'], array_flip(in_array($role,['card','panel'],true) ? ['radius','border'] : ['radius']));
    }

    public static function attributes(string $id, bool $preview = false, string $response = 'document'): string
    {
        $surface = self::SURFACES[$id] ?? null;
        $owner = $surface[0] ?? self::ADAPTERS[$id][0] ?? null;
        if ($owner === null || !af_adaptivethemeframework_owner_is_enabled($owner)
            || (!$preview && (defined('IN_ADMINCP') || !defined('ATF_VISUAL_API_ENABLED') || ATF_VISUAL_API_ENABLED !== true))) return '';
        if (!$preview && $id !== 'atf.modal.host') $GLOBALS['af_atf_visual_native_rendered'][$id] = $owner;
        $attributes = ' data-atf-component="'.$id.'" data-atf-state="default" data-atf-size="default"';
        $role = $surface[1] ?? (in_array($id,self::SHARED_ADAPTERS,true) ? self::ADAPTERS[$id][1] : null);
        if ($role === null) return $attributes;
        $shared = $surface[7] ?? 'atf.studio.'.$role;
        $attributes .= ' data-atf-shared-component="'.$shared.'"';
        if (!$preview && $response !== 'document' && self::nativeShared($id) !== null) {
            require_once dirname(__DIR__).'/Runtime/VisualAssets.php';
            $attributes .= \ATF\Runtime\VisualAssets::effectAttributes($shared);
        }
        return $attributes;
    }

    public static function nativeShared(string $id): ?string
    {
        $role = self::SURFACES[$id][1] ?? (in_array($id,self::SHARED_ADAPTERS,true) ? self::ADAPTERS[$id][1] : null);
        return in_array($role, ['panel','card'], true) ? 'atf.studio.'.$role : null;
    }

    /** The list is serialized in immutable build definitions. Older artifacts keep their original CSS. */
    public static function nativeBindings(array $catalog, string $root): string
    {
        $bindings = '';
        $tokens = Resolver::core();
        ksort($catalog, SORT_STRING);
        foreach ($catalog as $entry) {
            if (empty($entry['active']) || empty($entry['nativeShared'])) continue;
            $contract = $entry['contract'];
            $properties = [];
            foreach (self::nativeTokens($contract['role']) as $property=>$key) {
                $name = $property === 'radius' ? 'border-radius' : 'border-color';
                $properties[] = $name.':var('.$tokens[$key]['css'].')';
            }
            $bindings .= $root.' [data-atf-component="'.$contract['id'].'"][data-atf-shared-component]{'
                .implode(';',$properties)."}\n";
        }
        return $bindings;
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
                    'responseModes'=>$component['native_responses'] ?? (isset($component['native_source']) ? [] : ['document','fragment','modal']),
                    'source'=>$component['native_location'] ?? $component['native_source'] ?? null,
                    'nativeShared'=>$component['native_shared'] ?? null,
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
        if (empty($entry['active']) || $entry['nativeTag'] === null || !in_array($context['response'] ?? 'document', $entry['responseModes'], true)) return '';
        $context += ['response'=>'document'];
        $context['component'] = $id;
        $providers = af_adaptivethemeframework_components_for_slot($entry['slot'], $context);
        $provider = $providers[$entry['identity']] ?? null;
        return $provider ? af_adaptivethemeframework_render_component($provider, $context) : '';
    }

    public static function preview(string $id, string $variant, string $size, string $state, string $response = 'document', string $secondary = ''): string
    {
        if (!defined('IN_ADMINCP') || !\ATF\Application\StudioV1::allowed('preview')
            || empty(self::catalog()[$id]['preview'])) return '';
        return self::instance($id, compact('variant','size','state','response','secondary'));
    }

    private static function render(array $contract, mixed $model): string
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
            $content .= '<'.$slotTag.' data-atf-slot="'.$key.'"'.(!empty($slot['protected']) ? ' data-atf-slot-protected' : '')
                .'>'.$body.'</'.$slotTag.'>';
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
