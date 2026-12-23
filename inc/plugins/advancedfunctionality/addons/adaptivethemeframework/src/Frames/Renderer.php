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
        ?object $effect = null, ?array $size = null, bool $diagnostics = false, string $texture = '', array $library = []): string
    {
        if (!is_string($frame->family ?? null) || !is_numeric($frame->width ?? null)
            || !is_numeric($frame->height ?? null) || !is_object($frame->passport ?? null)) {
            throw new \DomainException('atf.build_frame');
        }
        $passport = json_decode(json_encode($frame->passport, JSON_THROW_ON_ERROR), true, 32, JSON_THROW_ON_ERROR);
        $plan = Geometry::inspect($role,$frame->family,$passport,(float)$frame->width,(float)$frame->height,$size,$diagnostics,$library);
        return self::compose($plan, $html, self::material($frame->recipe ?? '',$material,$effect), $diagnostics,$texture,$library);
    }

    public static function material(string $name, ?object $material, ?object $effect): array
    {
        if ($material === null && $effect === null) return [];
        if ($material === null || $effect === null) throw new \DomainException('atf.material_missing');
        Recipe::validate($name,$material,$effect);
        return ['paint'=>Recipe::paint($material), 'mode'=>$material->mode, 'base'=>$material->base,'highlight'=>$material->highlight,
            'shadow'=>$material->shadow] + array_intersect_key((array)$material, array_flip([...Recipe::SURFACE,'texture','textureRepeat','color']));
    }

    public static function texture(array $media, \ATF\Infrastructure\Storage $storage): string
    {
        require_once dirname(__DIR__).'/Assets/Media.php';
        [$facts,$bytes] = \ATF\Assets\Media::verifiedDerivative($storage, [
            'mime'=>$media['mime'],'original_hash'=>$media['source'],'derivative'=>json_encode($media,JSON_THROW_ON_ERROR),
        ]);
        if (!in_array($facts['mime'],['image/png','image/jpeg','image/webp','image/avif'],true) || strlen($bytes) > 1048576) {
            throw new \DomainException('atf.unverified_derivative');
        }
        return 'data:'.$facts['mime'].';base64,'.base64_encode($bytes);
    }

    public static function artwork(array $library, array $media, \ATF\Infrastructure\Storage $storage): array
    {
        require_once dirname(__DIR__).'/Assets/Media.php';
        $total = 0;
        foreach ($library as $id=>&$entry) {
            $resource = $media[$id] ?? throw new \DomainException('atf.frame_symbol');
            [$facts,$bytes] = \ATF\Assets\Media::verifiedDerivative($storage, [
                'mime'=>$resource['mime'],'original_hash'=>$resource['source'],
                'derivative'=>json_encode($resource,JSON_THROW_ON_ERROR),
            ]);
            $total += strlen($bytes);
            if ($total > 2097152 || !in_array($facts['mime'],['image/svg+xml','image/png','image/jpeg','image/webp','image/avif'],true)) {
                throw new \DomainException('atf.unverified_derivative');
            }
            $entry['data'] = 'data:'.$facts['mime'].';base64,'.base64_encode($bytes);
        }
        return $library;
    }

    /** The verified build can render the same plan without resolving mutable draft state. */
    public static function compose(array $plan, string $html, array $material = [], bool $diagnostics = false, string $texture = '', array $library = []): string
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
        $surface = '';
        if ($material) {
            if (!in_array($material['mode'] ?? null, Recipe::MODES, true)) throw new \DomainException('atf.material_mode');
            foreach (['base','highlight','shadow'] as $color) {
                if (!is_string($material[$color] ?? null) || !preg_match('/^#[a-f0-9]{6}$/iD', $material[$color])) {
                    throw new \DomainException('atf.material_color');
                }
            }
            $paint = Recipe::paint((object)$material);
            $surface = Recipe::decoration((object)$material);
        }
        $accent = (array)($material['color'] ?? []);
        if (preg_match('/^#[a-f0-9]{6}$/iD',$accent['value'] ?? '')) $surface .= 'border:1px solid '.$accent['value'].';';
        $decor = '<span aria-hidden="true" style="position:absolute;inset:0;pointer-events:none;background:'
            .self::escape($paint.';'.$surface).'"></span>';
        if ($texture !== '' && preg_match('~^data:image/(?:png|jpeg|webp|avif);base64,[a-z0-9+/=]+$~iD',$texture)) {
            $repeat = $material['textureRepeat'] ?? 'repeat';
            if (!in_array($repeat,Recipe::REPEAT,true)) throw new \DomainException('atf.material_surface');
            $decor .= '<span aria-hidden="true" style="position:absolute;inset:0;pointer-events:none;'
                .'background-image:url('.self::escape($texture).');background-repeat:'.$repeat.';background-size:'
                .(int)($material['textureScale'] ?? 100).'%;opacity:0.3"></span>';
        }
        $sprite = Geometry::sprite($plan['family']);
        foreach ($plan['pieces'] as $index=>$piece) {
            // A verified plan can reference only a symbol of this packaged sprite.
            $resource = $library[$piece['resourceRevisionId'] ?? 0] ?? [];
            $art = $resource['data'] ?? '';
            if (!isset($sprite['symbols'][$piece['symbol']]) && $art === '') throw new \DomainException('atf.frame_symbol');
            $decor .= self::piece($piece, $id.'-'.$index,$art,$resource['decoration'] ?? []);
            if ($diagnostics) {
                [$px,$py,$pw,$ph] = array_map([self::class,'number'], $piece['visualBounds']);
                $decor .= '<span data-atf-frame-piece="'.($piece['editorIndex'] ?? $index).'" style="position:absolute;pointer-events:none;outline:1px dotted orange;left:'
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
        return '<div class="atf-ornate atf-preview-frame" style="position:relative;isolation:isolate;padding:'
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

    /** Only published decorative pieces overlay the packaged Runtime frame. */
    public static function publishedDecoration(array $plan,array $library): string
    {
        static $instance = 0;
        $prefix = 'atf-svg-public-'.(++$instance);
        $markup = '';
        foreach ($plan['pieces'] as $index=>$piece) {
            $asset = $library[$piece['resourceRevisionId'] ?? 0] ?? [];
            if (!empty($asset['data']) && !empty($asset['decoration'])) {
                $markup .= self::piece($piece,$prefix.'-'.$index,$asset['data'],$asset['decoration'],true);
            }
        }
        if ($markup === '') return '';
        return '<svg aria-hidden="true" focusable="false" data-atf-svg-overlay style="position:absolute;inset:0;width:100%;height:100%;pointer-events:none;overflow:visible"'
            .' viewBox="0 0 '.self::vector($plan['size']).'">'.$markup.'</svg>';
    }

    public static function publishedFrame(array $entry, array $library, ?string $profile): string
    {
        static $instance = 0, $sprites = [];
        $prefix = 'atf-modular-'.(++$instance);
        $family = $entry['adaptive'][0]['plan']['family'];
        $markup = '';
        if ($family !== $profile && !isset($sprites[$family])) {
            $markup = Geometry::sprite($family)['markup'];
            $sprites[$family] = true;
        }
        $recipe = $entry['recipe'];
        $surface = $recipe ? 'background:'.$recipe['paint'].';'.Recipe::decoration((object)$recipe) : '';
        $mesh = $recipe ? ';--atf-profile-face:'.$recipe['base'].';--atf-profile-lip:'.$recipe['highlight']
            .';--atf-profile-shadow:'.$recipe['shadow'].';--atf-frame-metal:'.$recipe['base'].';' : '';
        $accent = $recipe['color']['value'] ?? '';
        if (preg_match('/^#[a-f0-9]{6}$/iD',$accent)) $surface .= 'border:1px solid '.$accent.';';
        $texture = $library[$recipe['texture']['resourceRevisionId'] ?? 0]['data'] ?? '';
        if ($texture !== '') {
            $surface .= 'background-image:url('.$texture.');background-repeat:'.($recipe['textureRepeat'] ?? 'repeat')
                .';background-size:'.(int)($recipe['textureScale'] ?? 100).'%;';
        }
        $motion = $recipe['motion'] ?? [];
        foreach ($entry['adaptive'] as $i=>$track) {
            $plan = $track['plan'];
            $start = [];
            $pieces = '';
            foreach ($plan['pieces'] as $j=>$piece) {
                $id = $piece['resourceRevisionId'] ?? 0;
                $asset = $library[$id] ?? [];
                $start[] = array_merge($piece['bounds'],$piece['localSize'],$piece['matrix'],$piece['clip']);
                $pieces .= self::piece($piece,$prefix.'-'.$i.'-'.$j,$asset['data'] ?? '',$asset['decoration'] ?? [],false,true);
            }
            $overflow = implode(' ',array_map(static fn(float $v): string => '-'.self::number($v).'px', $plan['overflow']));
            $origin = 'top:'.self::number($plan['overflow'][0]).'px;left:'.self::number($plan['overflow'][3]).'px'.self::escape($mesh);
            $meta = array_intersect_key($track,array_flip(['width','height','wide','tall'])) + ['start'=>$start];
            $markup .= '<span hidden data-atf-frame-track="'.self::escape(json_encode($meta,JSON_THROW_ON_ERROR))
                .'" style="inset:'.$overflow.'"><span class="atf-modular-frame-origin" style="'.$origin.'">'
                .'<span class="atf-modular-frame-surface" style="'.self::escape($surface).'"></span>'.$pieces.'</span></span>';
        }
        $attrs = $motion && $motion['intensity'] > 0 ? ' data-atf-frame-glow="'.self::escape(json_encode(
            array_intersect_key($motion,array_flip(['duration','delay','intensity','iterations','easing','direction','trigger']))
                + ['color'=>$recipe['highlight']],JSON_THROW_ON_ERROR)).'"' : '';
        return '<span data-atf-modular-frame aria-hidden="true"'.$attrs.'>'.$markup.'</span>';
    }

    private static function piece(array $piece, string $id, string $art = '', array $decor = [],bool $nested = false,
        bool $adaptive = false): string
    {
        [$x,$y,$w,$h] = $piece['bounds'];
        [$localW,$localH] = $piece['localSize'];
        [$cx,$cy,$cw,$ch] = $piece['clip'];
        $symbol = $piece['symbol'];
        $size = static fn(float $w,float $h): string => ' width="'.self::number($w).'" height="'.self::number($h).'"';
        $asset = static fn(float $w,float $h,bool $fit = false): string => '<image'.$size($w,$h)
            .' preserveAspectRatio="'.($fit ? 'xMidYMid meet' : 'none').'" href="'.self::escape($art).'"/>';
        $tile = $art !== '' ? $asset($localW,$localH,$piece['mode'] === 'fit') : '';
        if ($art === '') $tile = af_atf_frame_use($symbol,self::number($localW),self::number($localH));
        $clip = '<clipPath id="'.$id.'-clip"><rect x="'.self::number($cx).'" y="'.self::number($cy).'"'
            .$size($cw,$ch).'/></clipPath>';
        $defs = $clip;
        $opacity = 1;
        if (str_starts_with($piece['mode'], 'repeat-')) {
            $xAxis = $piece['mode'] === 'repeat-x';
            $period = $piece['period'];
            $offset = $piece['textureOrigin'][$xAxis ? 0 : 1] - $piece['phase'];
            [$tw,$th] = $xAxis ? [$period,$localH] : [$localW,$period];
            $defs .= '<pattern id="'.$id.'-repeat" patternUnits="userSpaceOnUse"'
                .($xAxis ? ' x="' : ' y="').self::number($offset).'"'.$size($tw,$th).'>'
                .($art !== '' ? $asset($tw,$th) : af_atf_frame_use($symbol,self::number($tw),self::number($th))).'</pattern>';
            $tile = '<rect'.$size($localW,$localH).' fill="url(#'.$id.'-repeat)"/>';
        }
        if ($decor && $art !== '') {
            require_once dirname(__DIR__).'/Assets/Decoration.php';
            $decor = \ATF\Assets\Decoration::validate($decor);
            $opacity = $decor['opacity']/100;
            if ($decor['material'] === 'solid') {
                $defs .= '<mask id="'.$id.'-paint" style="mask-type:alpha" maskUnits="userSpaceOnUse" x="0" y="0"'
                    .$size($localW,$localH).'>'.$tile.'</mask>';
                $tile = '<rect'.$size($localW,$localH).' fill="'.self::escape($decor['color']).'" mask="url(#'.$id.'-paint)"/>';
            }
        }
        $position = $nested ? ' x="'.self::number($x).'" y="'.self::number($y).'"'
            : ' style="position:absolute;pointer-events:none;left:'.self::number($x).'px;top:'.self::number($y).'px"';
        return '<svg aria-hidden="true" focusable="false"'.($adaptive ? ' data-atf-modular-piece data-atf-frame-part="'.self::escape($piece['part'])
            .'" data-atf-frame-layer="'.self::escape($piece['layer']).'"' : '')
            .' opacity="'.self::number($opacity).'"'.$position.$size($w,$h).'>'
            .'<defs>'.$defs.'</defs><g transform="matrix('.self::vector($piece['matrix']).')"><g clip-path="url(#'
            .$id.'-clip)">'.$tile.'</g></g></svg>';
    }
}
