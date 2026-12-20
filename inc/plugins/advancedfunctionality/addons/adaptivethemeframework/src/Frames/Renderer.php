<?php
declare(strict_types=1);

namespace ATF\Frames;

use ATF\Components\Recipe;

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Geometry.php';
require_once dirname(__DIR__).'/Components/Recipe.php';

/** Only trusted packaged sprites and numeric geometry reach the decoration layer. */
final class Renderer
{
    private static function number(float $value): string
    {
        return json_encode($value === -0.0 ? 0 : $value, JSON_THROW_ON_ERROR);
    }

    private static function vector(array $values): string
    {
        return implode(' ', array_map([self::class,'number'], $values));
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Geometry and material are resolved before creating any decorative markup. */
    public static function frame(string $role, object $frame, string $html, ?object $material = null,
        ?object $effect = null, ?array $size = null, bool $diagnostics = false): string
    {
        if (!is_string($frame->family ?? null) || !is_numeric($frame->width ?? null)
            || !is_numeric($frame->height ?? null) || !is_object($frame->passport ?? null)) {
            throw new \DomainException('atf.build_frame');
        }
        $passport = json_decode(json_encode($frame->passport, JSON_THROW_ON_ERROR), true, 32, JSON_THROW_ON_ERROR);
        $plan = Geometry::inspect($role,$frame->family,$passport,(float)$frame->width,(float)$frame->height,$size);
        return self::compose($plan, $html, self::material($frame->recipe ?? '',$material,$effect), $diagnostics);
    }

    public static function material(string $name, ?object $material, ?object $effect): array
    {
        if ($material === null && $effect === null) return [];
        if ($material === null || $effect === null) throw new \DomainException('atf.material_missing');
        Recipe::validate($name,$material,$effect);
        return ['paint'=>Recipe::paint($material), 'mode'=>$material->mode, 'base'=>$material->base,'highlight'=>$material->highlight,
            'shadow'=>$material->shadow];
    }

    /** The verified build can render the same plan without resolving mutable draft state. */
    public static function compose(array $plan, string $html, array $material = [], bool $diagnostics = false): string
    {
        static $instance = 0;
        $id = 'atf-plan-'.(++$instance);
        [$w,$h] = $plan['size'];
        [$top,$right,$bottom,$left] = $plan['safeInsets'];
        [$ot,$or,$ob,$ol] = $plan['overflow'];
        $style = 'position:relative;isolation:isolate;box-sizing:border-box;'
            .'width:'.self::number($w).'px;min-height:'.self::number($h).'px;'
            .'padding:'.implode(' ', array_map(static fn(float $v): string => self::number($v).'px', [$top,$right,$bottom,$left]));
        $mesh = $material ? '--atf-profile-face:'.$material['base']
            .';--atf-profile-lip:'.$material['highlight'].';--atf-profile-shadow:'.$material['shadow']
            .';--atf-frame-metal:'.$material['base'].';' : '';
        $paint = 'var(--atf-frame-background,var(--atf-color-surface-raised))';
        if ($material) {
            if (!in_array($material['mode'] ?? null, Recipe::MODES, true)) throw new \DomainException('atf.material_mode');
            foreach (['base','highlight','shadow'] as $color) {
                if (!is_string($material[$color] ?? null) || !preg_match('/^#[a-f0-9]{6}$/iD', $material[$color])) {
                    throw new \DomainException('atf.material_color');
                }
            }
            $paint = Recipe::paint((object)$material);
        }
        $decor = '<span aria-hidden="true" style="position:absolute;inset:0;pointer-events:none;background:'
            .self::escape($paint).'"></span>';
        $sprite = Geometry::sprite($plan['family']);
        foreach ($plan['pieces'] as $index=>$piece) {
            // A verified plan can reference only a symbol of this packaged sprite.
            if (!isset($sprite['symbols'][$piece['symbol']])) throw new \DomainException('atf.frame_symbol');
            $decor .= self::piece($piece, $id.'-'.$index);
            if ($diagnostics) {
                [$px,$py,$pw,$ph] = array_map([self::class,'number'], $piece['visualBounds']);
                $decor .= '<span style="position:absolute;pointer-events:none;outline:1px dotted orange;left:'
                    .$px.'px;top:'.$py.'px;width:'.$pw.'px;height:'.$ph.'px"></span>';
            }
        }
        $overflow = 'position:absolute;pointer-events:none;overflow:hidden;top:-'.self::number($ot).'px;right:-'
            .self::number($or).'px;bottom:-'.self::number($ob).'px;left:-'.self::number($ol).'px;';
        // Keep all overflow clipping on the inert artwork. Focus outlines and
        // interactive descendants are in a separate, ordinary flow layer.
        $layer = '<span aria-hidden="true" style="'.$overflow.self::escape($mesh).'"><span style="position:absolute;'
            .'top:'.self::number($ot).'px;left:'.self::number($ol).'px;width:'.self::number($w).'px;height:'
            .self::number($h).'px">'.$decor.'</span></span>';
        $inspection = $diagnostics
            ? '<span aria-hidden="true" style="position:absolute;inset:'.implode(' ', array_map(
                static fn(float $v): string => self::number($v).'px', [$top,$right,$bottom,$left]))
                .';outline:1px dashed teal;pointer-events:none"></span>' : '';
        return '<div class="atf-composed-frame" data-atf-frame-role="'.self::escape($plan['role']).'" style="'.$style.'">'
            .$layer.$inspection.'<div style="position:relative;min-inline-size:0;overflow-wrap:anywhere">'.$html.'</div></div>';
    }

    public static function diagnostic(string $code): string
    {
        global $lang;
        $key = str_replace('atf.', 'atf_studio_', $code);
        $label = $lang->{$key} ?? '';
        return $label !== '' ? $label.' ('.$code.')' : $code;
    }

    /** Preserve the packaged compositions and family CSS when a role has no custom recipe. */
    public static function preset(string $role, string $family, string $html): string
    {
        $markup = Geometry::closed(static fn(): string => Geometry::render($role,$family));
        // Keep the same first-level frame child required by the packaged CSS.
        $markup = preg_replace('/^<span /', '<span style="z-index:0;pointer-events:none" ', $markup, 1);
        return '<div class="atf-ornate atf-forum-card" style="position:relative;isolation:isolate;padding:'
            .'max(var(--atf-frame-ornament-inset,10px),var(--atf-space-3,12px))">'
            .$markup.'<div style="position:relative;z-index:1;min-inline-size:0">'.$html.'</div></div>';
    }

    public static function presetCss(string $family): string
    {
        $profile = af_atf_previewable_visual_families()[$family] ?? throw new \DomainException('atf.frame_identity');
        $root = dirname(__DIR__, 2).'/';
        $paths = array_merge(['assets/ornaments.css'], $profile['design']['css'] ?? []);
        $css = '';
        foreach ($paths as $path) $css .= file_get_contents($root.$path)."\n";
        return $css;
    }

    private static function piece(array $piece, string $id): string
    {
        [$x,$y,$w,$h] = $piece['bounds'];
        [$localW,$localH] = $piece['localSize'];
        [$cx,$cy,$cw,$ch] = $piece['clip'];
        $symbol = $piece['symbol'];
        $size = static fn(float $w,float $h): string => ' width="'.self::number($w).'" height="'.self::number($h).'"';
        $tile = af_atf_frame_use($symbol,self::number($localW),self::number($localH));
        $clip = '<clipPath id="'.$id.'-clip"><rect x="'.self::number($cx).'" y="'.self::number($cy).'"'
            .$size($cw,$ch).'/></clipPath>';
        $defs = $clip;
        if (str_starts_with($piece['mode'], 'repeat-')) {
            $xAxis = $piece['mode'] === 'repeat-x';
            $period = $piece['period'];
            $offset = $piece['textureOrigin'][$xAxis ? 0 : 1] - $piece['phase'];
            [$tw,$th] = $xAxis ? [$period,$localH] : [$localW,$period];
            // The tile is clipped at its native period, independently from the rail length.
            $defs .= '<pattern id="'.$id.'-repeat" patternUnits="userSpaceOnUse"'
                .($xAxis ? ' x="' : ' y="').self::number($offset).'"'.$size($tw,$th).'>'
                .af_atf_frame_use($symbol,self::number($tw),self::number($th)).'</pattern>';
            $tile = '<rect'.$size($localW,$localH).' fill="url(#'.$id.'-repeat)"/>';
        }
        return '<svg aria-hidden="true" focusable="false" style="position:absolute;pointer-events:none;'
            .'left:'.self::number($x).'px;top:'.self::number($y).'px"'.$size($w,$h).'>'
            .'<defs>'.$defs.'</defs><g transform="matrix('.self::vector($piece['matrix']).')"><g clip-path="url(#'
            .$id.'-clip)">'.$tile.'</g></g></svg>';
    }
}
