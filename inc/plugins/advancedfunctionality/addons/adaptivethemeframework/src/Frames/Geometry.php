<?php
declare(strict_types=1);

namespace ATF\Frames;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

/** Compile-time local coordinates in CSS pixels. No arbitrary CSS or inline SVG. */
final class Geometry
{
    private const ROLES = ['page', 'category', 'forum', 'card', 'statistics', 'metric', 'navigation',
        'drawer', 'modal', 'separator', 'forum-status', 'header', 'header-block', 'header-separator',
        'post', 'thread-banner', 'post-plaque', 'post-signature', 'post-reputation',
        'thread-editor', 'post-divider', 'signature-divider'];
    public const LAYERS = ['surface', 'rear', 'edge', 'content', 'ornament', 'interactive'];

    private static function number(mixed $n, float $min = 0, float $max = 32768): float
    {
        if ((!is_int($n) && !is_float($n)) || !is_finite($n) || $n < $min || $n > $max) {
            throw new DomainException('atf.frame_bounds');
        }
        return (float)$n;
    }

    private static function vector(mixed $values, int $count, int $min = 0): array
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
        return af_atf_component_frame($role, $family);
    }

    /** Validate normalized, already oriented pieces against the effective packaged sprite. */
    public static function inspect(string $role, string $family, array $passport, float $width, float $height): array
    {
        self::number($width, 1);
        self::number($height, 1);
        $profile = af_atf_resolve_visual_family($family);
        if ($profile['id'] !== $family || !in_array($role, self::ROLES, true)
            || ($passport['role'] ?? null) !== $role) {
            throw new DomainException('atf.frame_identity');
        }
        [$top, $right, $bottom, $left] = self::vector($passport['safeInsets'] ?? null, 4);
        [$ot, $or, $ob, $ol] = self::vector($passport['overflow'] ?? null, 4);
        if ($left + $right >= $width || $top + $bottom >= $height) {
            throw new DomainException('atf.frame_no_content');
        }
        $pieces = $passport['pieces'] ?? null;
        if (!is_array($pieces) || !array_is_list($pieces) || count($pieces) > 128) {
            throw new DomainException('atf.frame_pieces');
        }
        $joints = $plan = [];
        foreach ($pieces as $piece) {
            $part = $piece['part'] ?? null;
            $mode = $piece['mode'] ?? null;
            $layer = $piece['layer'] ?? null;
            if (!is_string($part) || !preg_match('/^[a-z0-9-]+$/D', $part)
                || !in_array($layer, ['rear', 'edge', 'ornament'], true)
                || !in_array($mode, ['fixed', 'stretch-x', 'stretch-y', 'repeat-x', 'repeat-y'], true)) {
                throw new DomainException('atf.frame_piece');
            }
            $symbol = af_atf_frame_symbol($part, $family);
            if ($symbol === '' || !empty($profile['design']['css_only'])) {
                throw new DomainException('atf.frame_symbol');
            }
            [$vx, $vy, $vw, $vh] = self::vector($piece['viewBox'] ?? null, 4, -32768);
            [$x, $y, $w, $h] = self::vector($piece['bounds'] ?? null, 4, -32768);
            if (min($vw, $vh, $w, $h) <= 0 || $x < -$ol || $y < -$ot
                || $x + $w > $width + $or || $y + $h > $height + $ob) {
                throw new DomainException('atf.frame_overflow');
            }
            if ($mode === 'fixed' && abs($w / $vw - $h / $vh) > 0.0001) {
                throw new DomainException('atf.frame_distortion');
            }
            if ($mode !== 'fixed' && !in_array($part, str_ends_with($mode, '-x')
                ? ['edge', 'card-edge'] : ['vertical', 'card-vertical'], true)) {
                throw new DomainException('atf.frame_stretch');
            }
            if ($layer !== 'rear' && $x < $width - $right && $x + $w > $left
                && $y < $height - $bottom && $y + $h > $top) {
                throw new DomainException('atf.frame_content_collision');
            }
            $anchors = $piece['anchors'] ?? [];
            if (!is_array($anchors) || count($anchors) > 8 || ($mode !== 'fixed' && count($anchors) !== 2)) {
                throw new DomainException('atf.frame_anchors');
            }
            foreach ($anchors as $joint => $anchor) {
                [$ax, $ay, $dx, $dy] = self::vector($anchor, 4, -32768);
                if ($ax < $vx || $ay < $vy || $ax > $vx + $vw || $ay > $vy + $vh
                    || abs(hypot($dx, $dy) - 1) > 0.0001 || !is_string($piece['material'] ?? null)) {
                    throw new DomainException('atf.frame_anchor');
                }
                $joints[$joint][] = [$x + ($ax - $vx) * $w / $vw, $y + ($ay - $vy) * $h / $vh,
                    $dx, $dy, $piece['material'], self::number($piece['thickness'] ?? null, 0.01),
                    self::number($piece['phase'] ?? 0)];
            }
            $plan[] = ['symbol' => $symbol, 'layer' => $layer, 'mode' => $mode,
                'bounds' => [$x, $y, $w, $h], 'pointerEvents' => 'none', 'ariaHidden' => true];
        }
        foreach ($joints as $ends) {
            if (count($ends) !== 2) {
                throw new DomainException('atf.frame_open_joint');
            }
            [$a, $b] = $ends;
            if (hypot($a[0] - $b[0], $a[1] - $b[1]) > 0.01 || hypot($a[2] + $b[2], $a[3] + $b[3]) > 0.0001
                || array_slice($a, 4) !== array_slice($b, 4)) {
                throw new DomainException('atf.frame_joint_mismatch');
            }
        }
        usort($plan, static fn($a, $b) => array_search($a['layer'], self::LAYERS, true)
            <=> array_search($b['layer'], self::LAYERS, true));
        return ['content' => [$left, $top, $width - $left - $right, $height - $top - $bottom], 'pieces' => $plan];
    }
}
