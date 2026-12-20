<?php
declare(strict_types=1);

namespace ATF\Components;

use ATF\Contracts\SchemaRegistry;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once dirname(__DIR__).'/Contracts/SchemaRegistry.php';

/** Presentation-only views. Functional forms and privileged actions stay with their owners. */
final class VisualContract
{
    private const TAGS = ['button' => 'button', 'badge' => 'span', 'card' => 'article', 'panel' => 'div'];
    private const TYPES = ['button' => 'primitive', 'badge' => 'primitive', 'card' => 'composite', 'panel' => 'layout'];

    private static function key(mixed $key): bool
    {
        return is_string($key) && preg_match('/^[a-z][a-z0-9_.-]{0,95}$/D', $key) === 1;
    }

    /** The slot registry is the only registry. No secondary renderer loop. */
    public static function register(array $provider, array $contract, callable $viewModel): bool
    {
        $role = $contract['role'] ?? '';
        if (!is_string($role) || !isset(self::TAGS[$role])
            || ($contract['version'] ?? null) !== SchemaRegistry::version('component')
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
        $required = $role === 'button' ? ['default', 'hover', 'active', 'focus', 'disabled', 'loading'] : ['default'];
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
        if (!$mandatory || isset(self::catalog()[$contract['id']])) {
            return false;
        }
        $provider['atf_visual_v1'] = $contract;
        $provider['renderer'] = static function (array $context, array $component) use ($viewModel, $contract): string {
            try {
                $html = self::render($contract, $viewModel($context, $component));
                $GLOBALS['af_atf_visual_rendered'][$component['identity']] = true;
                return $html;
            } catch (DomainException $error) {
                error_log('[ATF] invalid view '.$contract['id']);
                return '';
            }
        };
        return af_adaptivethemeframework_register_component($provider);
    }

    /** Shared contracts for the closed editor and the scheduler. Never inject a public slot. */
    public static function registerStudio(): void
    {
        foreach (['card'=>['title','description','meta'], 'button'=>['label']] as $role=>$names) {
            $id = 'atf.studio.'.$role;
            $provider = ['owner'=>AF_ADAPTIVETHEMEFRAMEWORK_ID, 'key'=>$id, 'slot'=>'studio.preview',
                'context'=>['component'=>$id],
                'visibility'=>static fn(): bool => defined('IN_ADMINCP') && \ATF\Application\StudioV1::allowed('preview')];
            $contract = ['id'=>$id, 'owner'=>$provider['owner'], 'version'=>SchemaRegistry::version('component'),
                'role'=>$role,'type'=>self::TYPES[$role], 'criticality'=>'presentation',
                'variants'=>['default','accent'], 'sizes'=>['default','compact'],
                'states'=>['default','hover','focus','active','disabled','loading'],
                'slots'=>array_fill_keys($names, ['required'=>true,'max'=>1])];
            self::register($provider, $contract, static function (array $context) use ($role): array {
                $slots = $role === 'card'
                    ? ['title'=>['Раздел форума'], 'description'=>['Последние обсуждения'], 'meta'=>['12 тем']]
                    : ['label'=>['Открыть раздел']];
                return ['slots'=>$slots,'variant'=>$context['variant'] ?? 'default',
                    'size'=>$context['size'] ?? 'default','states'=>[$context['state'] ?? 'default']];
            });
        }
    }

    /** Adapters keep functional HTML with its existing provider. Slot names describe safe preview text. */
    private const ADAPTERS = [
        'mybb.profile.fields'=>['panel','member.php',['fields']],
        'mybb.pm.navigation'=>['panel','private.php',['folders','management']],
        'mybb.userlist.card'=>['card','userlist.php',['avatar','identity','metadata']],
        'atf.modal.host'=>['panel','modal',['content']],
    ];

    public static function attributes(string $id): string
    {
        if (!isset(self::ADAPTERS[$id]) || !defined('ATF_VISUAL_API_ENABLED') || ATF_VISUAL_API_ENABLED !== true) return '';
        require_once dirname(__DIR__).'/Runtime/Safety.php';
        if (\ATF\Runtime\Safety::mode() !== 'normal') return '';
        return ' data-atf-component="'.$id.'" data-atf-state="default" data-atf-size="default"';
    }

    public static function catalog(): array
    {
        $catalog = [];
        foreach (self::ADAPTERS as $id=>[$role,$route,$slots]) {
            $contract = ['id'=>$id, 'version'=>SchemaRegistry::version('component'),
                'owner'=>str_starts_with($id, 'mybb.') ? 'mybb' : 'adaptivethemeframework',
                'role'=>$role, 'type'=>self::TYPES[$role], 'criticality'=>'protected',
                'variants'=>['default'], 'sizes'=>['default'], 'states'=>['default'],
                'slots'=>array_fill_keys($slots, ['required'=>true, 'max'=>1])];
            $catalog[$id] = ['identity'=>$id, 'active'=>true, 'route'=>$route, 'contract'=>$contract];
        }
        foreach ($GLOBALS['af_adaptivethemeframework_components'] ?? [] as $identity => $component) {
            $contract = $component['atf_visual_v1'] ?? null;
            if (is_array($contract)) {
                $catalog[$contract['id']] = ['identity' => $identity, 'contract' => $contract,
                    'active' => af_adaptivethemeframework_owner_is_enabled($component['owner'])];
            }
        }
        return $catalog;
    }

    public static function preview(string $id, string $variant, string $size, string $state): string
    {
        $entry = self::catalog()[$id] ?? null;
        if (empty($entry['active'])) throw new DomainException('atf.preview_unavailable');
        if (in_array($id, ['atf.studio.card','atf.studio.button'], true)) {
            return af_adaptivethemeframework_render_slot('studio.preview', ['component'=>$id] + compact('variant','size','state'));
        }
        $contract = $entry['contract'];
        $slots = [];
        foreach ($contract['slots'] as $name=>$slot) $slots[$name] = [$name];
        return self::render($contract, compact('slots','variant','size') + ['states'=>[$state]]);
    }

    private static function render(array $contract, mixed $model): string
    {
        if (!is_array($model) || !is_array($model['slots'] ?? null)
            || array_diff_key($model['slots'], $contract['slots'])) {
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
        $disabled = in_array('disabled', $states, true) || in_array('loading', $states, true);
        if ($disabled) {
            $states = array_diff($states, ['hover', 'active']);
        }
        $content = '';
        foreach ($contract['slots'] as $key => $slot) {
            $items = $model['slots'][$key] ?? [];
            if (!is_array($items) || !array_is_list($items) || count($items) > $slot['max']
                || ($slot['required'] && !$items)) {
                throw new DomainException('atf.slot_bounds');
            }
            foreach ($items as $text) {
                if (!is_string($text) || trim($text) === '') {
                    throw new DomainException('atf.invalid_text');
                }
                $content .= '<span data-atf-slot="'.$key.'">'.htmlspecialchars_uni($text).'</span>';
            }
        }
        $role = $contract['role'];
        $tag = self::TAGS[$role];
        $attrs = $tag === 'button' ? ' type="button"'.($disabled ? ' disabled' : '') : '';
        if (in_array('loading', $states, true)) {
            $attrs .= ' aria-busy="true"';
        }
        return '<'.$tag.$attrs.' class="atf-'.$role.' atf-'.$role.'--'.$variant.'" data-atf-component="'
            .$contract['id'].'" data-atf-size="'.$size.'" data-atf-state="'.implode(' ', $states).'">'
            .$content.'</'.$tag.'>';
    }
}
