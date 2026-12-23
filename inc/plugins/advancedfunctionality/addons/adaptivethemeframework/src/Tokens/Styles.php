<?php
declare(strict_types=1);

namespace ATF\Tokens;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Resolver.php';
require_once dirname(__DIR__).'/Components/Recipe.php';

final class Styles
{
    /**
     * Render only resolved, typed declarations. The caller supplies a trusted
     * family/document selector. Context selectors come from the token schema.
     */
    public static function rules(string $root, array $resolved, ?array $previous = null, ?string $layer = null, bool $documentTokens = false, ?array $familyBase = null): string
    {
        $values = $resolved['values'];
        $groups = $protected = [];
        foreach (Resolver::core() as $id=>$rule) {
            if (!isset($rule['css']) || $values[$id] === null
                || (isset($rule['target']) && $resolved['origins'][$id] === 'base')) continue;
            if ($previous !== null && Resolver::display($previous['values'][$id]) === Resolver::display($values[$id])) {
                continue;
            }
            $value = match ($rule['type']) {
                'color' => strtolower($values[$id]),
                'number', 'dimension' => Resolver::display($values[$id]),
                default => throw new DomainException('atf.build_css_value'),
            };
            if ($layer !== null && str_starts_with($id, 'status.')) {
                $protected[$rule['css']] = $value;
            } else {
                $groups[$rule['target'] ?? ''][$rule['css']] = $value;
            }
        }
        if ($previous === null || $documentTokens && $layer === 'family') {
            foreach (\ATF\Components\Recipe::COLORS as $token) {
                $groups['']['--atf-material-family-'.substr($token,6)] = strtolower(($familyBase ?? $resolved)['values'][$token]);
            }
        }
        if ($previous === null) {
            $groups['']['--atf-frame-background'] = \ATF\Components\Recipe::paint((object)[
                'mode'=>$values['material.frame.mode'], 'base'=>strtolower($values['material.frame.base']),
                'highlight'=>strtolower($values['material.frame.highlight']),
                'shadow'=>strtolower($values['material.frame.shadow']),
            ]);
        }

        ksort($groups, SORT_STRING);
        $css = '';
        foreach ($groups as $target=>$properties) {
            ksort($properties, SORT_STRING);
            $selector = $target === '' ? $root : $root.' :is('.$target.')';
            $css .= $selector."{\n";
            foreach ($properties as $key=>$value) $css .= "  {$key}: {$value};\n";
            $css .= "}\n";
        }
        if ($layer === null) return $css;
        // Published document tokens must override unlayered defaults from existing MyBB/AF stylesheets.
        // Protected status declarations retain their explicit cascade layer.
        if ($css !== '' && !$documentTokens) $css = '@layer '.$layer.' {'.$css."}\n";
        if ($protected) {
            ksort($protected, SORT_STRING);
            $css .= '@layer protected {'.$root."{\n";
            foreach ($protected as $key=>$value) $css .= "  {$key}: {$value};\n";
            $css .= "}}\n";
        }
        return $css;
    }
}
