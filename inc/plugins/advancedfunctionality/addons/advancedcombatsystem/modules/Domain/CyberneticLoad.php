<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Numeric.php';

final class AF_ACS_CyberneticLoad
{
    public static function project(array $installed, ?array $anatomy): array
    {
        $total = 0;
        $known = true;
        $contributions = [];
        foreach ($installed as $id=>$implant) {
            $state = !$implant['functional'] ? 'damaged' : ($implant['active'] ? 'active' : 'inactive');
            $units = $implant['definition']['rules']['loads'][$state] ?? null;
            $contributions[$id] = $units;
            if (!is_int($units) || $units < 0) {
                $known = false;
                continue;
            }
            $total += $units;
        }
        $capacity = $anatomy['capacity'] ?? null;
        $result = ['used'=>$known ? $total : null,'capacity'=>$capacity,'percent'=>null,'state'=>'unavailable',
            'contributions'=>$contributions,'thresholds'=>[...($anatomy['thresholds'] ?? [70,90]),100]];
        if (!$known || !is_int($capacity) || $capacity <= 0) return $result;
        $percent = AF_ACS_Numeric::number(($total * 100) / $capacity);
        [$first,$second] = $result['thresholds'];
        $result['percent'] = $percent;
        $result['state'] = match (true) {
            $total > $capacity => 'critical',
            $total * 100 > $capacity * $second => 'limit',
            $total * 100 > $capacity * $first => 'elevated',
            default => 'stable',
        };
        return $result;
    }
}
