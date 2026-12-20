<?php
declare(strict_types=1);

namespace ATF\Contracts;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Uses the loaded ATF providers, including their visibility and asset rules. */
final class RuntimeV1
{
    public static function family(?string $requested = null): array
    {
        return af_atf_resolve_visual_family($requested);
    }

    public static function active(): string
    {
        return af_atf_active_visual_family();
    }

    public static function register(array $component): bool
    {
        return af_adaptivethemeframework_register_component($component);
    }

    public static function registerVisual(array $provider, array $contract, callable $viewModel): bool
    {
        require_once dirname(__DIR__).'/Components/VisualContract.php';
        return \ATF\Components\VisualContract::register($provider, $contract, $viewModel);
    }

    public static function slot(string $slot, array $context = []): string
    {
        return af_adaptivethemeframework_render_slot($slot, $context);
    }

    /** Render a registered instance after the shared AF owner/context checks. */
    public static function component(string $id, array $context = []): string
    {
        require_once dirname(__DIR__).'/Components/VisualContract.php';
        return \ATF\Components\VisualContract::instance($id, $context);
    }

    /** Response facts come only from the visual renderer after permission filtering. */
    public static function assets(string $response): array
    {
        require_once dirname(__DIR__).'/Runtime/VisualAssets.php';
        $rendered = array_keys($GLOBALS['af_atf_visual_rendered'] ?? []);
        return \ATF\Runtime\VisualAssets::collect(self::active(), $response, $rendered);
    }

    public static function documentAssets(): string
    {
        require_once dirname(__DIR__).'/Runtime/VisualAssets.php';
        $rendered = array_keys($GLOBALS['af_atf_visual_rendered'] ?? []);
        return \ATF\Runtime\VisualAssets::document(self::active(), $rendered);
    }

    public static function frame(string $role, ?string $family = null, ?object $configuration = null, array $context = []): string
    {
        require_once dirname(__DIR__).'/Frames/Geometry.php';
        if ($configuration === null) return \ATF\Frames\Geometry::render($role, $family);
        $html = $context['content'] ?? '';
        if (defined('IN_ADMINCP')) {
            if (!\ATF\Application\StudioV1::allowed('preview')) return '';
        } else {
            require_once dirname(__DIR__).'/Runtime/Safety.php';
            if (!defined('ATF_VISUAL_API_ENABLED') || ATF_VISUAL_API_ENABLED !== true
                || !defined('ATF_STUDIO_FLAGS') || (ATF_STUDIO_FLAGS['runtime_v2_enabled'] ?? false) !== true
                || \ATF\Runtime\Safety::mode() !== 'normal') return $html;
        }
        require_once dirname(__DIR__).'/Frames/Renderer.php';
        return \ATF\Frames\Renderer::frame($role,$configuration,$html,$context['material'] ?? null,
            $context['effect'] ?? null,$context['size'] ?? null);
    }

    public static function appearance(array $index, string $default, ?array $account, array $guest, bool $reduced): array
    {
        require_once dirname(__DIR__).'/Runtime/Appearance.php';
        return \ATF\Runtime\Appearance::resolve($index, $default, $account, $guest, $reduced);
    }

    /** Entitlements and preset access must come from AdvancedAppearance. */
    public static function scope(string $surface, string $mode, bool $entitled, bool $viewerOptOut,
        bool $presetAllowed, bool $recipeAllowed, string $motion, bool $reduced): array
    {
        $personal = in_array($surface, ['postbit','profile','thread','avatar','decor'], true)
            && !$viewerOptOut && $entitled;
        $appearance = !$personal ? 'base' : match ($mode) {
            'personal' => $presetAllowed ? 'personal' : 'base',
            'adaptive' => 'adaptive',
            default => 'base',
        };
        $element = match ($surface) {
            'postbit','profile' => 'local',
            'avatar','decor' => $personal && $recipeAllowed ? 'recipe' : 'none',
            'application','character-sheet' => 'sheet',
            'acs','ability','item' => 'semantic',
            default => 'none',
        };
        $animate = !$reduced && in_array($motion, ['full','moderate'], true)
            && in_array($element, ['recipe','sheet'], true);
        return ['appearance'=>$appearance, 'element'=>$element, 'motion'=>$animate ? $motion : 'minimal'];
    }

    public static function elementPolicy(string $surface, string $motion): array
    {
        $family = self::family();
        $policies = $family['elementPolicy'] ?? [];
        $scope = self::scope($surface, 'adaptive', false, false, false, false, $motion, false);
        $sheet = $scope['element'] === 'sheet';
        $cap = $sheet ? match ($motion) {'full'=>100, 'moderate'=>50, default=>0} : 0;
        $limit = $policies[$surface]['effectBudget'] ?? 100;
        return ['family'=>$family['id'], 'scope'=>$scope['element'], 'motion'=>$scope['motion'],
            'effectBudget'=>min($cap, is_int($limit) ? max(0,min(100,$limit)) : 100)];
    }

    public static function appearancePreferences(): array
    {
        require_once dirname(__DIR__).'/Runtime/Panel.php';
        return \ATF\Runtime\Panel::preferences();
    }

    public static function preferences(): array
    {
        return af_adaptivethemeframework_presentation_preferences();
    }
}
