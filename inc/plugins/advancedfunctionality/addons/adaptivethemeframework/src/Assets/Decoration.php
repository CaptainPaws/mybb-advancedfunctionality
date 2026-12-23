<?php
declare(strict_types=1);

namespace ATF\Assets;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class Decoration
{
    public const ROLES = ['corner','horizontal','vertical','center','side','overhang','pendant',
        'crystal','separator','icon','free'];
    public const OPTIONS = [
        'anchorX'=>['start','center','end'], 'anchorY'=>['start','center','end'],
        'mirror'=>['none','x','y','both'], 'layer'=>['rear','edge','ornament'],
        'material'=>['original','solid'],
    ];
    public const NUMBERS = [
        'width'=>[4,1024], 'height'=>[4,1024], 'x'=>[0,100], 'y'=>[0,100],
        'offsetX'=>[-512,512], 'offsetY'=>[-512,512], 'rotate'=>[0,270],
        'opacity'=>[0,100], 'overflow'=>[0,128], 'safeInset'=>[0,120],
    ];
    public const DEFAULTS = [
        'role'=>'free','width'=>96,'height'=>96,'x'=>50,'y'=>50,'offsetX'=>0,'offsetY'=>0,
        'anchorX'=>'center','anchorY'=>'center','rotate'=>0,'mirror'=>'none','layer'=>'ornament',
        'opacity'=>100,'material'=>'original','color'=>'#c9a764','overflow'=>0,'safeInset'=>16,
    ];

    public static function input(object $request): array
    {
        $result = [];
        foreach (self::DEFAULTS as $key=>$default) {
            $value = $request->get_input('decor_'.$key);
            if (isset(self::NUMBERS[$key])) {
                if (!preg_match('/^-?[0-9]{1,4}$/D',$value)) throw new DomainException('atf.decoration_settings');
                $value = (int)$value;
            }
            $result[$key] = $value;
        }
        return self::validate($result);
    }

    public static function validate(array $data): array
    {
        if (array_diff_key($data,self::DEFAULTS)) throw new DomainException('atf.decoration_settings');
        $data += self::DEFAULTS;
        foreach (self::OPTIONS+['role'=>self::ROLES] as $key=>$choices) {
            if (!in_array($data[$key],$choices,true)) throw new DomainException('atf.decoration_settings');
        }
        foreach (self::NUMBERS as $key=>[$min,$max]) {
            if (!is_int($data[$key]) || $data[$key] < $min || $data[$key] > $max) {
                throw new DomainException('atf.decoration_settings');
            }
        }
        if ($data['rotate'] % 90 !== 0 || !is_string($data['color']) || !preg_match('/^#[a-f0-9]{6}$/iD',$data['color'])) {
            throw new DomainException('atf.decoration_settings');
        }
        return $data;
    }
}
