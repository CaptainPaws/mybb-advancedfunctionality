<?php
declare(strict_types=1);

namespace ATF\Frames;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class PieceOverflow extends DomainException
{
    public function __construct(
        public readonly int $index,
        public readonly string $part,
        public readonly array $edges
    ) {
        parent::__construct('atf.frame_overflow');
    }
}

/** Compile-time local coordinates in CSS pixels. No arbitrary CSS or inline SVG. */
final class Geometry
{
    public const ROLES = ['page', 'category', 'forum', 'card', 'statistics', 'metric', 'navigation',
        'drawer', 'modal', 'avatar', 'separator', 'forum-status', 'header', 'header-block', 'header-separator',
        'post', 'profile', 'thread-banner', 'post-plaque', 'post-signature', 'post-reputation',
        'thread-editor', 'post-divider', 'signature-divider'];
    public const LAYERS = ['surface', 'rear', 'edge', 'content', 'ornament', 'interactive'];

    private static function number(mixed $n, float $min = 0, float $max = 32768): float
    {
        if ((!is_int($n) && !is_float($n)) || !is_finite($n) || $n < $min || $n > $max) {
            throw new DomainException('atf.frame_bounds');
        }
        return (float)$n;
    }

    private static function vector(mixed $values, int $count, float $min = 0): array
    {
        if (!is_array($values) || !array_is_list($values) || count($values) !== $count) {
            throw new DomainException('atf.frame_vector');
        }
        return array_map(static fn($v) => self::number($v, $min), $values);
    }

    public static function render(string $role, ?string $family): string
    {
        if (!in_array($role, self::ROLES, true)) {
            throw new DomainException('atf.frame_role');
        }
        return af_atf_component_frame($role === 'avatar' ? 'card' : $role, $family);
    }

    /** Use the established preview profile in ACP and in a scheduled build alike. */
    public static function closed(callable $render): mixed
    {
        $value = null;
        af_atf_with_family_render_mode(true, static function () use ($render,&$value): void {
            $value = $render();
        });
        return $value;
    }

    public static function sprite(string $family): array
    {
        return self::closed(static fn(): array => af_atf_frame_sprite($family));
    }

    /** Describe only the artwork in the effective, repository-owned sprite. */
    public static function resources(string $family): array
    {
        static $catalogs = [];
        $sprite = self::sprite($family);
        $digest = hash('sha256', $sprite['markup']);
        if (isset($catalogs[$digest])) return $catalogs[$digest];
        $catalog = [];
        preg_match_all('~<symbol\b[^>]*>~i', $sprite['markup'], $tags);
        foreach ($tags[0] as $tag) {
            if (!preg_match('~\sid="([a-z0-9-]+)"~D', $tag, $id)
                || !str_starts_with($id[1], $sprite['prefix'])
                || !preg_match('~\sviewBox="([-0-9. ,]+)"~D', $tag, $box)) continue;
            $viewBox = preg_split('/[ ,]+/', trim($box[1]));
            if (count($viewBox) !== 4 || count(array_filter($viewBox, 'is_numeric')) !== 4) continue;
            $viewBox = array_map('floatval', $viewBox);
            $part = substr($id[1], strlen($sprite['prefix']));
            $kind = match (true) {
                preg_match('/(?:^|-)corner$|^hull-(?:nw|ne|sw|se)$/D', $part) === 1 => 'corner',
                preg_match('/(?:^|-)(?:edge|rail|track)$/D', $part) === 1 && $viewBox[2] > $viewBox[3] => 'horizontal',
                preg_match('/(?:^|-)(?:vertical|riser|track)$/D', $part) === 1 && $viewBox[3] > $viewBox[2] => 'vertical',
                str_contains($part, 'separator') || $part === 'category-end' => 'separator',
                in_array($part, ['crest','clasp','canopy','gem'], true) => 'center',
                default => 'ornament',
            };
            $modes = match ($kind) {
                'horizontal' => ['fixed','stretch-x','repeat-x'],
                'vertical' => ['fixed','stretch-y','repeat-y'],
                default => ['fixed'],
            };
            if (!str_contains($tag, 'preserveAspectRatio="none"')) {
                $modes = array_values(array_filter($modes, static fn(string $mode): bool => !str_starts_with($mode, 'stretch-')));
            }
            $catalog[$part] = ['symbol'=>$id[1], 'kind'=>$kind, 'viewBox'=>$viewBox,
                'intrinsic'=>array_slice($viewBox, 2), 'modes'=>$modes];
        }
        return $catalogs[$digest] = $catalog;
    }

    public static function libraryResource(int $id, array $media, array $decoration = []): array
    {
        $viewBox = $media['geometry']['viewBox'] ?? [0,0,$media['width'] ?? 0,$media['height'] ?? 0];
        $viewBox = self::vector($viewBox,4,-32768);
        if ($id < 1 || min($viewBox[2],$viewBox[3]) <= 0) throw new DomainException('atf.frame_viewbox');
        $resource = ['symbol'=>'atf-library-'.$id,'kind'=>'ornament','viewBox'=>$viewBox,
            'intrinsic'=>array_slice($viewBox,2),'modes'=>['fixed'],'resourceRevisionId'=>$id];
        if ($decoration && ($media['mime'] ?? '') === 'image/svg+xml') {
            require_once dirname(__DIR__).'/Assets/Decoration.php';
            $resource['decoration'] = \ATF\Assets\Decoration::validate($decoration);
            if (in_array($decoration['role'],['corner','horizontal','vertical'],true)) $resource['kind'] = $decoration['role'];
        }
        $resource['modes'] = match ($resource['kind']) {
            'horizontal'=>['fixed','stretch-x','repeat-x'],
            'vertical'=>['fixed','stretch-y','repeat-y'],
            default=>['fixed'],
        };
        if (($media['mime'] ?? '') === 'image/svg+xml') $resource['modes'][] = 'fit';
        return $resource;
    }

    public static function libraryIds(array $passport): array
    {
        $ids = [];
        $collect = static function (array $pieces) use (&$ids): void {
            foreach ($pieces as $piece) {
                if (!isset($piece['resourceRevisionId'])) continue;
                $id = $piece['resourceRevisionId'];
                if (!is_int($id) || $id < 1 || count($ids) >= 32 && !isset($ids[$id])) {
                    throw new DomainException('atf.frame_symbol');
                }
                $ids[$id] = $id;
            }
        };
        $collect($passport['pieces'] ?? []);
        foreach (self::responsive($passport) as $rule) $collect($rule['pieces'] ?? []);
        return array_values($ids);
    }

    /** Compile one local geometry plan at actual component dimensions. */
    public static function inspect(string $role, string $family, array $passport, float $width, float $height,
        ?array $size = null, bool $diagnostics = false, array $library = []): array
    {
        $nominal = [self::number($width, 1), self::number($height, 1)];
        [$width, $height] = self::vector($size ?? $nominal, 2, 1);
        $profile = self::closed(static fn(): array => af_atf_resolve_visual_family($family));
        if ($profile['id'] !== $family || !in_array($role, self::ROLES, true) || ($passport['role'] ?? null) !== $role) {
            throw new DomainException('atf.frame_identity');
        }
        $version = $passport['version'] ?? 1;
        if (!in_array($version, [1,2], true) || array_diff(array_keys($passport),
            $version === 1 ? ['role','safeInsets','overflow','pieces']
                : ['role','safeInsets','overflow','pieces','version','minSize','maxSize','responsive'])) {
            throw new DomainException('atf.frame_version');
        }

        $rules = $version === 2 ? self::responsive($passport) : [];
        [$minWidth,$minHeight] = self::vector($passport['minSize'] ?? ($version === 2 ? $nominal : [1,1]), 2, 1);
        [$maxWidth,$maxHeight] = self::vector($passport['maxSize'] ?? ($version === 2 ? $nominal : [32768,32768]), 2, 1);
        if ($minWidth > $maxWidth || $minHeight > $maxHeight
            || $width < $minWidth || $width > $maxWidth || $height < $minHeight || $height > $maxHeight) {
            throw new DomainException('atf.frame_size_limit');
        }
        foreach ($rules as $max=>$rule) {
            if ($width <= $max) {
                $passport = $rule + $passport;
                break;
            }
        }
        [$top,$right,$bottom,$left] = self::vector($passport['safeInsets'] ?? null, 4);
        [$ot,$or,$ob,$ol] = self::vector($passport['overflow'] ?? null, 4);
        if ($version === 2 && max($ot,$or,$ob,$ol) > 256) throw new DomainException('atf.frame_overflow');
        if ($left + $right >= $width || $top + $bottom >= $height) throw new DomainException('atf.frame_no_content');

        $pieces = $passport['pieces'] ?? null;
        if (!is_array($pieces) || !array_is_list($pieces) || count($pieces) > 128) {
            throw new DomainException('atf.frame_pieces');
        }
        $catalog = self::resources($family);
        $joints = $plan = [];
        foreach ($pieces as $pieceIndex=>$piece) {
            if (!is_array($piece) || array_diff(array_keys($piece), $version === 2
                ? ['part','kind','mode','layer','viewBox','bounds','anchors','thickness','phase','material',
                    'rotate','mirror','scale','scaleLimits','attach','intrinsic','minSize','maxSize','visualBounds','textureOrigin','period','resourceRevisionId','coat']
                : ['part','mode','layer','viewBox','bounds','anchors','thickness','phase','material'])) {
                throw new DomainException('atf.frame_fields');
            }
            if (isset($piece['coat']) && !is_bool($piece['coat'])) throw new DomainException('atf.frame_fields');
            $part = $piece['part'] ?? null;
            $mode = $piece['mode'] ?? null;
            $layer = $piece['layer'] ?? null;
            if (!is_string($part) || !preg_match('/^[a-z0-9-]+$/D', $part)
                || !in_array($layer, ['rear','edge','ornament'], true)
                || !in_array($mode, ['fixed','stretch-x','stretch-y','repeat-x','repeat-y','fit'], true)) {
                throw new DomainException('atf.frame_piece');
            }
            if (isset($piece['resourceRevisionId'])) {
                $id = $piece['resourceRevisionId'];
                if ($version !== 2 || !is_int($id) || $part !== 'library-'.$id) throw new DomainException('atf.frame_symbol');
                $resource = $library[$id] ?? throw new DomainException('atf.frame_symbol');
            } else {
                $resource = $catalog[$part] ?? throw new DomainException('atf.frame_symbol');
            }
            if ($version === 2 && (($piece['kind'] ?? $resource['kind']) !== $resource['kind']
                || !in_array($mode, $resource['modes'], true))) throw new DomainException('atf.frame_resource_mode');
            if ($mode === 'fit' && ($version !== 2 || $layer !== 'rear' || !isset($resource['resourceRevisionId']))) {
                throw new DomainException('atf.frame_resource_mode');
            }
            if ($version === 1 && $mode !== 'fixed' && !in_array($part, str_ends_with($mode, '-x')
                ? ['edge','card-edge'] : ['vertical','card-vertical'], true)) throw new DomainException('atf.frame_stretch');

            $viewBox = self::vector($piece['viewBox'] ?? null, 4, -32768);
            [$vx,$vy,$vw,$vh] = $viewBox;
            if (min($vw,$vh) <= 0 || ($version === 2 && $viewBox !== $resource['viewBox'])) {
                throw new DomainException('atf.frame_viewbox');
            }
            $intrinsic = self::vector($piece['intrinsic'] ?? $resource['intrinsic'], 2, 0.01);
            if ($version === 2 && abs($intrinsic[0] / $intrinsic[1] - $vw / $vh) > 0.0001) {
                throw new DomainException('atf.frame_intrinsic');
            }

            [$x,$y,$w,$h] = self::vector($piece['bounds'] ?? null, 4, -32768);
            $rotate = $piece['rotate'] ?? 0;
            $mirror = $piece['mirror'] ?? 'none';
            $scale = self::number($piece['scale'] ?? 1, 0.05, 16);
            [$minScale,$maxScale] = self::vector($piece['scaleLimits'] ?? [0.05,16], 2, 0.05);
            if ($minScale > $maxScale || $maxScale > 16
                || !in_array($rotate, [0,90,180,270], true) || !in_array($mirror, ['none','x','y','both'], true)
                || (preg_match('/^hull-(?:nw|ne|sw|se)$/D', $part) && ($rotate !== 0 || $mirror !== 'none'))) {
                throw new DomainException('atf.frame_orientation');
            }
            $attach = $piece['attach'] ?? ['start','start'];
            if (!is_array($attach) || !array_is_list($attach) || count($attach) !== 2) {
                throw new DomainException('atf.frame_attachment');
            }
            $rotated = $rotate === 90 || $rotate === 270;
            // Bounds are in the component's axes. Rotation only affects the resource inside them.
            [$x,$w] = self::axis($x, $w * $scale, $width - $nominal[0], $attach[0],
                $mode === 'fit' || ($rotated ? str_ends_with($mode, '-y') : str_ends_with($mode, '-x')));
            [$y,$h] = self::axis($y, $h * $scale, $height - $nominal[1], $attach[1],
                $mode === 'fit' || ($rotated ? str_ends_with($mode, '-x') : str_ends_with($mode, '-y')));
            [$localWidth,$localHeight] = $rotated ? [$h,$w] : [$w,$h];
            [$minW,$minH] = self::vector($piece['minSize'] ?? [0.01,0.01], 2, 0.01);
            [$maxW,$maxH] = self::vector($piece['maxSize'] ?? [32768,32768], 2, 0.01);
            if (min($vw,$vh) <= 0 || $localWidth < $minW || $localWidth > $maxW
                || $localHeight < $minH || $localHeight > $maxH) throw new DomainException('atf.frame_piece_size');
            if ($version === 2 && $mode !== 'fit') {
                // An extendable rail keeps the resource scale on its cross axis.
                // A fixed piece retains its intrinsic proportions in both axes.
                $effective = str_ends_with($mode, '-x') ? $localHeight / $intrinsic[1] : $localWidth / $intrinsic[0];
                if ($effective < $minScale || $effective > $maxScale) throw new DomainException('atf.frame_piece_size');
            }
            if ($mode === 'fixed' && abs($localWidth / $vw - $localHeight / $vh) > 0.0001) {
                throw new DomainException('atf.frame_distortion');
            }
            $transform = self::matrix($rotate, $mirror, $localWidth, $localHeight);
            $visual = self::vector($piece['visualBounds'] ?? $viewBox, 4, -32768);
            if ($visual[2] <= 0 || $visual[3] <= 0 || $visual[0] < $vx || $visual[1] < $vy
                || $visual[0]+$visual[2] > $vx+$vw || $visual[1]+$visual[3] > $vy+$vh) {
                throw new DomainException('atf.frame_visual_bounds');
            }
            [$sx,$sy] = [$localWidth / $vw,$localHeight / $vh];
            $repeat = str_starts_with($mode, 'repeat-');
            if ($repeat && $visual !== $viewBox) throw new DomainException('atf.frame_repeat_bounds');
            $a = self::point($transform, ($visual[0]-$vx)*$sx, ($visual[1]-$vy)*$sy);
            $b = self::point($transform, ($visual[0]+$visual[2]-$vx)*$sx, ($visual[1]+$visual[3]-$vy)*$sy);
            $clip = [($visual[0]-$vx)*$sx, ($visual[1]-$vy)*$sy, $visual[2]*$sx, $visual[3]*$sy];
            [$x1,$y1,$x2,$y2] = [$x+min($a[0],$b[0]),$y+min($a[1],$b[1]),$x+max($a[0],$b[0]),$y+max($a[1],$b[1])];
            $edges = array_filter([
                'top'=>-$ot-$y1, 'right'=>$x2-$width-$or, 'bottom'=>$y2-$height-$ob, 'left'=>-$ol-$x1,
            ], static fn(float $excess): bool => $excess > 0.0001);
            if ($edges) throw new PieceOverflow($pieceIndex, $part, $edges);
            if ($layer !== 'rear' && $x1 < $width-$right && $x2 > $left && $y1 < $height-$bottom && $y2 > $top) {
                throw new DomainException('atf.frame_content_collision');
            }

            $anchors = $piece['anchors'] ?? [];
            if (!is_array($anchors) || count($anchors) > 8 || (in_array($mode,['stretch-x','stretch-y','repeat-x','repeat-y'],true)
                && (($version === 1 || $anchors) && count($anchors) !== 2))) {
                throw new DomainException('atf.frame_anchors');
            }
            $textureOrigin = self::vector($piece['textureOrigin'] ?? [0,0], 2, -32768);
            $phase = self::number($piece['phase'] ?? 0, $version === 2 ? -32768 : 0);
            $xAxis = str_ends_with($mode, '-x') || ($mode === 'fixed' && $vw >= $vh);
            $naturalPeriod = $xAxis ? $vw * $sy : $vh * $sx;
            $period = isset($piece['period']) || $repeat
                ? self::number($piece['period'] ?? $naturalPeriod, 0.01) : null;
            if ($repeat && abs($period-$naturalPeriod) > 0.01) throw new DomainException('atf.frame_repeat_period');
            if ($repeat && ($xAxis ? $localWidth : $localHeight) / $period > 256) {
                throw new DomainException('atf.frame_repeat_budget');
            }
            $endsSeen = [];
            foreach ($anchors as $joint=>$anchor) {
                if ($version === 2 && !preg_match('/^[a-z0-9_-]{1,48}$/Di', (string)$joint)) throw new DomainException('atf.frame_joint_id');
                [$ax,$ay,$dx,$dy] = self::vector($anchor, 4, -32768);
                $material = $piece['material'] ?? null;
                if ($ax < $vx || $ay < $vy || $ax > $vx+$vw || $ay > $vy+$vh
                    || abs(hypot($dx,$dy)-1) > 0.0001 || !is_string($material)
                    || ($version === 2 && !preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $material))) {
                    throw new DomainException('atf.frame_anchor');
                }
                $thickness = self::number($piece['thickness'] ?? null, 0.01);
                if ($version === 2) {
                    $depth = match ($resource['kind']) {
                        'horizontal'=>$localHeight, 'vertical'=>$localWidth,
                        default=>min($localWidth,$localHeight),
                    };
                    if ($thickness > $depth+0.0001) throw new DomainException('atf.frame_thickness');
                    if ($mode !== 'fixed') {
                        $along = $xAxis ? ($ax-$vx)/$vw : ($ay-$vy)/$vh;
                        if ($along === 0.0) $end = 'start';
                        elseif (abs($along-1) <= 0.000001) $end = 'end';
                        else throw new DomainException('atf.frame_anchor_edge');
                        if (isset($endsSeen[$end])) throw new DomainException('atf.frame_anchor_edge');
                        $endsSeen[$end] = true;
                    }
                }
                [$px,$py] = self::point($transform, ($ax-$vx)*$sx, ($ay-$vy)*$sy);
                [$tx,$ty] = $version === 1 ? [$dx,$dy] : self::point($transform, $dx*$sx,$dy*$sy, false);
                $length = hypot($tx,$ty);
                $textureOffset = $xAxis ? $textureOrigin[0] : $textureOrigin[1];
                $distance = $xAxis ? ($ax-$vx)*$sx : ($ay-$vy)*$sy;
                $joints[$joint][] = [$x+$px,$y+$py,$tx/$length,$ty/$length,$material,
                    $thickness,
                    $period === null ? $phase : $phase+$distance-$textureOffset,$period];
            }
            $plan[] = ['symbol'=>$resource['symbol'],'part'=>$part,'kind'=>$resource['kind'],'viewBox'=>$resource['viewBox'],
                'intrinsic'=>$intrinsic,'layer'=>$layer,'mode'=>$mode,'bounds'=>[$x,$y,$w,$h],
                'visualBounds'=>[$x1,$y1,$x2-$x1,$y2-$y1],'localSize'=>[$localWidth,$localHeight],
                'matrix'=>$transform,'clip'=>$clip,'period'=>$period,'textureOrigin'=>$textureOrigin,'phase'=>$phase,
                'pointerEvents'=>'none','ariaHidden'=>true]
                + (isset($resource['resourceRevisionId']) ? ['resourceRevisionId'=>$resource['resourceRevisionId']] : [])
                + (!empty($piece['coat']) ? ['coat'=>true] : [])
                + ($diagnostics ? ['editorIndex'=>$pieceIndex] : []);
        }
        foreach ($joints as $ends) {
            if (count($ends) !== 2) throw new DomainException('atf.frame_open_joint');
            [$a,$b] = $ends;
            $error = abs($a[6]-$b[6]);
            if ($a[7] !== null && $b[7] !== null && abs($a[7]-$b[7]) <= 0.0001) {
                $error = fmod($error, $a[7]);
                $error = min($error, $a[7]-$error);
            }
            if (hypot($a[0]-$b[0],$a[1]-$b[1]) > 0.01 || hypot($a[2]+$b[2],$a[3]+$b[3]) > 0.0001
                || $a[4] !== $b[4] || abs($a[5]-$b[5]) > 0.0001 || $error > 0.01
                || ($version === 2 && (($a[7] === null) !== ($b[7] === null)
                    || ($a[7] !== null && abs($a[7]-$b[7]) > 0.0001)))) {
                throw new DomainException('atf.frame_joint_mismatch');
            }
        }
        usort($plan, static fn(array $a,array $b): int => array_search($a['layer'],self::LAYERS,true)
            <=> array_search($b['layer'],self::LAYERS,true));
        return ['version'=>$version,'family'=>$family,'role'=>$role,'size'=>[$width,$height],
            'safeInsets'=>[$top,$right,$bottom,$left],'overflow'=>[$ot,$or,$ob,$ol],
            'content'=>[$left,$top,$width-$left-$right,$height-$top-$bottom],'pieces'=>$plan];
    }

    /** Freeze the reference plan and validate endpoints of every responsive interval. */
    public static function plans(string $role, string $family, array $passport, float $width, float $height, array $library = []): array
    {
        $base = self::inspect($role,$family,$passport,$width,$height,null,false,$library);
        if ($base['version'] === 1) return ['base'=>$base, 'responsive'=>[]];

        [$minW,$minH] = self::vector($passport['minSize'] ?? [$width,$height], 2, 1);
        [$maxW,$maxH] = self::vector($passport['maxSize'] ?? [$width,$height], 2, 1);
        $rules = self::responsive($passport);
        $starts = [$minW];
        $ends = [];
        foreach (array_keys($rules) as $boundary) {
            if ($boundary < $minW || $boundary > $maxW) throw new DomainException('atf.frame_responsive_limit');
            if ((float)$boundary === $maxW) break;
            $ends[] = (float)$boundary;
            $starts[] = $boundary + 0.000001;
        }
        $ends[] = $maxW;
        $plans = [];
        foreach ($starts as $i=>$from) {
            foreach (array_unique([$from,$ends[$i]], SORT_REGULAR) as $w) {
                foreach (array_unique([$minH,$maxH], SORT_REGULAR) as $h) {
                    self::inspect($role,$family,$passport,$width,$height,[$w,$h],false,$library);
                    $plans[] = [$w,$h];
                }
            }
        }
        return ['base'=>$base, 'responsive'=>$plans];
    }

    /** Freeze affine geometry per validated width interval for the public ResizeObserver. */
    public static function adaptive(string $role, string $family, array $passport, float $width, float $height, array $library): array
    {
        if (($passport['version'] ?? 1) !== 2) return [];
        [$minW,$minH] = self::vector($passport['minSize'] ?? [$width,$height], 2, 1);
        [$maxW,$maxH] = self::vector($passport['maxSize'] ?? [$width,$height], 2, 1);
        // Existing fixed-size decoration snapshots keep their packaged fallback.
        if ($minW === $maxW && $minH === $maxH) return [];
        $tracks = [];
        $start = $minW;
        $boundaries = array_unique([...array_keys(self::responsive($passport)), $maxW], SORT_REGULAR);
        foreach ($boundaries as $end) {
            $from = $tracks ? min($start + 0.000001, $end) : $start;
            $plan = self::inspect($role,$family,$passport,$width,$height,[$from,$minH],false,$library);
            $wide = self::inspect($role,$family,$passport,$width,$height,[$end,$minH],false,$library);
            $tall = self::inspect($role,$family,$passport,$width,$height,[$from,$maxH],false,$library);
            $fields = static fn(array $piece): array => array_merge($piece['bounds'],$piece['localSize'],$piece['matrix'],$piece['clip']);
            $tracks[] = ['plan'=>$plan, 'width'=>[$start,$end], 'height'=>[$minH,$maxH],
                'wide'=>array_map($fields,$wide['pieces']), 'tall'=>array_map($fields,$tall['pieces'])];
            $start = $end;
        }
        return $tracks;
    }

    /** Stored material assignments are owned by the recipe, including adaptive pieces. */
    public static function bindMaterial(array $passport, string $material, bool $validate = false): array
    {
        $bind = static function (mixed $pieces) use ($material,$validate): array {
            if (!is_array($pieces) || !array_is_list($pieces) || count($pieces) > 128) {
                throw new DomainException('atf.frame_pieces');
            }
            foreach ($pieces as &$piece) {
                if (!is_array($piece) || ($validate && ($piece['material'] ?? null) !== $material)) {
                    throw new DomainException('atf.frame_material');
                }
                $piece['material'] = $material;
            }
            unset($piece);
            return $pieces;
        };
        $passport['pieces'] = $bind($passport['pieces'] ?? null);
        foreach (self::responsive($passport) as $max=>$rule) {
            if (array_key_exists('pieces', $rule)) $passport['responsive'][$max]['pieces'] = $bind($rule['pieces']);
        }
        return $passport;
    }

    private static function responsive(array $passport): array
    {
        $rules = $passport['responsive'] ?? [];
        if (!is_array($rules) || array_is_list($rules) && $rules !== [] || count($rules) > 8) {
            throw new DomainException('atf.frame_responsive');
        }
        foreach ($rules as $width=>$rule) {
            if (!is_int($width) || $width < 1 || $width > 32768 || !is_array($rule)
                || array_diff(array_keys($rule), ['pieces','safeInsets','overflow'])) {
                throw new DomainException('atf.frame_responsive');
            }
        }
        ksort($rules, SORT_NUMERIC);
        return $rules;
    }

    private static function axis(float $offset, float $extent, float $delta, mixed $attach, bool $flow): array
    {
        return match ($attach) {
            'start'=>[$offset,$extent], 'center'=>[$offset+$delta/2,$extent], 'end'=>[$offset+$delta,$extent],
            'fill'=>$flow ? [$offset,$extent+$delta] : throw new DomainException('atf.frame_attachment'),
            default=>throw new DomainException('atf.frame_attachment'),
        };
    }

    private static function matrix(int $rotate, string $mirror, float $w, float $h): array
    {
        [$a,$b,$c,$d,$e,$f] = match ($rotate) {
            0=>[1,0,0,1,0,0], 90=>[0,1,-1,0,$h,0],
            180=>[-1,0,0,-1,$w,$h], 270=>[0,-1,1,0,0,$w],
        };
        $mx = in_array($mirror,['x','both'],true);
        $my = in_array($mirror,['y','both'],true);
        return [$mx ? -$a : $a,$mx ? -$b : $b,$my ? -$c : $c,$my ? -$d : $d,
            $e+($mx ? $a*$w : 0)+($my ? $c*$h : 0),$f+($mx ? $b*$w : 0)+($my ? $d*$h : 0)];
    }

    private static function point(array $m, float $x, float $y, bool $offset = true): array
    {
        return [$m[0]*$x+$m[2]*$y+($offset ? $m[4] : 0),$m[1]*$x+$m[3]*$y+($offset ? $m[5] : 0)];
    }
}
