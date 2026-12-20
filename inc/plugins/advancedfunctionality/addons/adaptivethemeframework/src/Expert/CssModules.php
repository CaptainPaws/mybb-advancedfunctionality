<?php
declare(strict_types=1);

namespace ATF\Expert;

use DomainException;
use Sabberworm\CSS\OutputFormat;
use Sabberworm\CSS\Parser;
use Sabberworm\CSS\RuleSet\DeclarationBlock;
use Sabberworm\CSS\Settings;
use Sabberworm\CSS\Value\Color;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class CssModules
{
    public const MAX_SOURCE = 16384;
    public const MAX_MODULES = 8;

    // Foreground overrides apply to text-only primitives, keeping controls and
    // their inherited text, focus indicators and functional states protected.
    private const TARGETS = [
        '.atf-text'=>['atf.studio.text', ['color']],
        '.atf-badge'=>['atf.studio.badge', ['color','background-color','border-color']],
        '.atf-card'=>['atf.studio.card', ['background-color','border-color']],
        '.atf-panel'=>['atf.studio.panel', ['background-color','border-color']],
    ];

    public static function compile(array $modules, string $family, array $contracts): array
    {
        if (!preg_match('/^[a-z][a-z0-9-]{0,95}$/D', $family) || count($modules) > self::MAX_MODULES) {
            throw new DomainException('atf.css_limit');
        }
        $output = [];
        $scope = 'html[data-atf-build-family="'.$family.'"] > body.atf-active ';
        foreach ($modules as $module) {
            if (!$module instanceof \stdClass || count((array)$module) !== 2
                || !is_string($module->id ?? null) || !preg_match('/^[a-z][a-z0-9-]{0,31}$/D', $module->id)
                || isset($output[$module->id]) || !is_string($module->source ?? null)) {
                throw new DomainException('atf.css_module');
            }
            $rules = self::rules($module->source);
            $output[$module->id] = '';
            foreach ($rules as [$targets, $declarations]) {
                foreach ($targets as $target) {
                    [$id, $allowed] = self::TARGETS[$target] ?? [null, []];
                    if (!$id || empty($contracts[$id]['active'])) throw new DomainException('atf.css_selector');
                    if (array_diff_key($declarations, array_fill_keys($allowed, true))) {
                        throw new DomainException('atf.css_property');
                    }
                    // Restrict changes to normal presentation. A later functional state
                    // continues to use the component contract.
                    $state = $id === 'atf.studio.badge' || $id === 'atf.studio.text' ? '' : ':not(:hover,:active,:focus-within)';
                    $output[$module->id] .= $scope.$target.'[data-atf-component="'.$id
                        .'"][data-atf-state="default"]'.$state.'{';
                    foreach ($declarations as $name=>$value) $output[$module->id] .= $name.':'.$value.';';
                    $output[$module->id] .= "}\n";
                }
            }
        }
        return $output;
    }

    private static function rules(string $source): array
    {
        if (strlen($source) > self::MAX_SOURCE) throw new DomainException('atf.css_limit');
        if (trim($source) === '') return [];
        if (!function_exists('iconv')) throw new DomainException('atf.css_dependency');
        // The grammar intentionally excludes escapes, at-rules, functions,
        // URLs and non-class selectors before passing input to the AST parser.
        if (!preg_match('/^[a-zA-Z0-9.#,:;{}\- \r\n\t]+$/D', $source)) {
            throw new DomainException('atf.css_syntax');
        }
        self::autoload();
        try {
            $nodes = (new Parser($source, Settings::create()->beStrict()))->parse()->getContents();
        } catch (\Sabberworm\CSS\Parsing\SourceException $error) {
            throw new DomainException('atf.css_syntax', 0, $error);
        }
        if (count($nodes) > 64) throw new DomainException('atf.css_limit');
        $rules = [];
        foreach ($nodes as $node) {
            if (!$node instanceof DeclarationBlock) throw new DomainException('atf.css_syntax');
            $selectors = $node->getSelectors();
            $declarations = $node->getDeclarations();
            if (!$selectors || count($selectors) > 4 || !$declarations || count($declarations) > 3) {
                throw new DomainException('atf.css_syntax');
            }
            $properties = [];
            foreach ($declarations as $declaration) {
                $name = $declaration->getPropertyName();
                $color = $declaration->getValue();
                if ($declaration->getIsImportant() || !$color instanceof Color || isset($properties[$name])) {
                    throw new DomainException('atf.css_property');
                }
                $hex = $color->render(OutputFormat::createCompact()->setRGBHashNotation(true));
                if (!preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $hex)) {
                    throw new DomainException('atf.css_property');
                }
                $properties[$name] = strtolower($hex);
            }
            $rules[] = [array_map(static fn($selector): string => $selector->getSelector(), $selectors), $properties];
        }
        return $rules;
    }

    private static function autoload(): void
    {
        if (class_exists(Parser::class, false)) return;
        $root = dirname(__DIR__, 2).'/vendor/php-css-parser/src/';
        spl_autoload_register(static function (string $class) use ($root): void {
            if (!str_starts_with($class, 'Sabberworm\\CSS\\')) return;
            $path = $root.str_replace('\\', '/', substr($class, 15)).'.php';
            if (is_file($path)) require_once $path;
        });
        require_once $root.'Rule/Rule.php';
        require_once $root.'RuleSet/RuleContainer.php';
    }
}
