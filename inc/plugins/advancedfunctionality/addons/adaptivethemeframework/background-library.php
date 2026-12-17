<?php
/** Managed forum-wide backgrounds, independent of banner and character media. */
if (!defined('IN_MYBB')) die('No direct access');
require_once dirname(__DIR__, 2).'/forum-header.php';
af_forum_header_require('adaptivethemeframework/visual-families.php');

function af_atf_background_ranges(): array
{
    return [
        'shade'=>[af_atf_header_lang('shade'),0,100,65,'%'],
        'brightness'=>[af_atf_header_lang('brightness'),40,150,100,'%'],
        'contrast'=>[af_atf_header_lang('contrast'),50,150,100,'%'],
        'saturation'=>[af_atf_header_lang('saturation'),0,160,100,'%'],
        'blur'=>[af_atf_header_lang('blur'),0,8,0,' px'],
        'vignette'=>[af_atf_header_lang('vignette'),0,80,0,'%'],
        'grain'=>[af_atf_header_lang('grain'),0,100,0,'%'],
        'grain_size'=>[af_atf_header_lang('grain_size'),32,128,64,''],
        'tint_alpha'=>[af_atf_header_lang('tint_alpha'),0,65,0,'%'],
        'x'=>[af_atf_header_lang('horizontal_position'),0,100,50,'%'],
        'y'=>[af_atf_header_lang('vertical_position'),0,100,50,'%'],
        'scale'=>[af_atf_header_lang('scale'),100,175,100,'%'],
    ];
}

function af_atf_background_options(): array
{
    return [
        'fit'=>[af_atf_header_lang('fit'), ['cover'=>af_atf_header_lang('cover'),'contain'=>af_atf_header_lang('contain'),'auto'=>af_atf_header_lang('original_size')]],
        'repeat'=>[af_atf_header_lang('repeat'), ['no-repeat'=>af_atf_header_lang('no_repeat'),'repeat'=>af_atf_header_lang('repeat_on')]],
        'attachment'=>[af_atf_header_lang('attachment'), ['fixed'=>af_atf_header_lang('fixed'),'scroll'=>af_atf_header_lang('scroll')]],
    ];
}

function af_atf_background_colors(): array
{
    return [
        'shade_color'=>[af_atf_header_lang('shade_color'), '#060C15'],
        'tint'=>[af_atf_header_lang('tint_color'), '#000000'],
    ];
}

function af_atf_background_effects(array $input, bool $strict = false): ?array
{
    $effects = [];
    foreach (af_atf_background_ranges() as $key => [, $min, $max, $default]) {
        $value = $input[$key] ?? $default;
        $valid = (is_int($value) || (is_string($value) && ctype_digit($value)))
            && (int)$value >= $min && (int)$value <= $max;
        if (!$valid && $strict) return null;
        $effects[$key] = $valid ? (int)$value : $default;
    }
    foreach (af_atf_background_options() as $key => [, $options]) {
        $default = array_key_first($options);
        $value = $input[$key] ?? $default;
        $valid = is_string($value) && isset($options[$value]);
        if (!$valid && $strict) return null;
        $effects[$key] = $valid ? $value : $default;
    }
    foreach (af_atf_background_colors() as $key => [, $default]) {
        $color = $input[$key] ?? $default;
        $valid = af_atf_preset_hex($color);
        if (!$valid && $strict) return null;
        $effects[$key] = $valid ? strtoupper($color) : $default;
    }
    $grainEnabled = $input['grain_enabled'] ?? ($effects['grain'] > 0 ? '1' : '0');
    if (!in_array($grainEnabled, ['0','1',0,1], true)) {
        if ($strict) return null;
        $grainEnabled = '0';
    }
    $effects['grain_enabled'] = (int)$grainEnabled;
    return $effects;
}

function af_atf_background_id(string $id): bool
{
    return !in_array($id, ['default','none'], true) && preg_match('/^[a-z][a-z0-9-]{0,23}$/D', $id) === 1;
}

function af_atf_background_path(string $path): bool
{
    return preg_match('~^(images|uploads)/(?:[a-z0-9_-]+/)*[a-z0-9_.-]+\.(?:avif|gif|jpe?g|png|webp)$~iD', $path) === 1;
}

function af_atf_background_file(string $path): ?string
{
    if (!af_atf_background_path($path)) return null;
    $root = realpath(MYBB_ROOT);
    if ($root === false) return null;
    $directory = explode('/', $path, 2)[0];
    $base = $root.DIRECTORY_SEPARATOR.$directory;
    $file = realpath($root.'/'.$path);
    return realpath($base) === $base && $file !== false && str_starts_with($file, $base.DIRECTORY_SEPARATOR)
        && is_file($file) ? $file : null;
}

function af_atf_background_original_path(mixed $path): bool
{
    return is_string($path) && ($path === '' || preg_match(
        '~^uploads/af_atf_backgrounds/(?:\.originals/)?[a-f0-9]{32}\.original$~D', $path
    ));
}

function af_atf_normalize_background_library(array $settings, array $stored): array
{
    if (is_array($stored['records'] ?? null)) {
        $source = $stored['records'];
    } else {
        $source = [];
        $lines = preg_split('/\R/', (string)($settings['af_atf_style_collection'] ?? ''));
        foreach ($lines as $line) {
            [$id, $title, $path] = array_pad(array_map('trim', explode('|', $line, 3)), 3, '');
            if (!af_atf_background_id($id) || isset($source[$id]) || !af_atf_background_path($path)) continue;
            $source[$id] = ['label'=>$title, 'image'=>$path, 'order'=>count($source) * 10];
        }
    }

    $records = [];
    foreach ($source as $id => $record) {
        if (!is_string($id) || !af_atf_background_id($id) || !is_array($record)) continue;
        $label = $record['label'] ?? '';
        $image = $record['image'] ?? '';
        if (!is_string($label) || trim($label) === '' || strlen($label) > 180 || !is_string($image) || !af_atf_background_path($image)) continue;
        $thumbnail = $record['thumbnail'] ?? '';
        $original = $record['original'] ?? '';
        $records[$id] = [
            'label'=>$label, 'image'=>$image,
            'thumbnail'=>is_string($thumbnail) && af_atf_background_path($thumbnail) ? $thumbnail : '',
            'original'=>af_atf_background_original_path($original) ? $original : '',
            'enabled'=>in_array($record['enabled'] ?? true, [true,1,'1'], true),
            'order'=>max(0, min(9999, (int)($record['order'] ?? 0))),
            'effects'=>af_atf_background_effects((array)($record['effects'] ?? [])),
        ];
    }
    uasort($records, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);
    $default = $stored['default'] ?? $settings['af_atf_style_default_background'] ?? 'default';
    $stock = is_array($stored['stock'] ?? null) ? $stored['stock'] : [];
    $stock = $stock ? [
        'image'=>is_string($stock['image'] ?? null) && af_atf_background_path($stock['image']) ? $stock['image'] : '',
        'thumbnail'=>is_string($stock['thumbnail'] ?? null) && af_atf_background_path($stock['thumbnail']) ? $stock['thumbnail'] : '',
        'original'=>isset($stock['original']) && af_atf_background_original_path($stock['original']) ? $stock['original'] : '',
        'effects'=>af_atf_background_effects((array)($stock['effects'] ?? [])),
    ] : [];
    return [
        'stock'=>$stock,
        'records'=>$records, 'default'=>is_string($default) ? $default : 'default',
        'enabled'=>in_array($stored['enabled'] ?? $settings['af_atf_style_backgrounds'] ?? '1', [true,1,'1'], true),
        'allow_none'=>in_array($stored['allow_none'] ?? $settings['af_atf_style_no_background'] ?? '1', [true,1,'1'], true),
    ];
}

function af_atf_background_css_url(string $url): string
{
    return 'url("'.str_replace(['\\','"','<','>',"\r","\n"], ['\5C ','\22 ','\3C ','\3E ','\D ','\A '], $url).'")';
}

function af_atf_background_tokens(array $effects, string $image): string
{
    $css = $image !== '' ? '--atf-style-background-image:'.af_atf_background_css_url($image).';' : '';
    $css .= '--atf-bg-filter:brightness('.$effects['brightness'].'%) contrast('.$effects['contrast'].'%) saturate('
        .$effects['saturation'].'%) blur('.$effects['blur'].'px);';
    $css .= '--atf-bg-shade:'.($effects['shade'] / 100).';--atf-bg-tint:'.$effects['tint'].';--atf-bg-tint-alpha:'.$effects['tint_alpha'].'%;';
    $css .= '--atf-bg-shade-color:'.$effects['shade_color'].';--atf-bg-vignette:'.$effects['vignette'].'%;';
    $grain = $effects['grain_enabled'] ? $effects['grain'] : 0;
    $css .= '--atf-bg-grain:'.($grain / 100).';--atf-bg-grain-display:'.($grain > 0 ? 'block' : 'none')
        .';--atf-bg-grain-size:'.$effects['grain_size'].'px;';
    $css .= '--atf-bg-position:'.$effects['x'].'% '.$effects['y'].'%;--atf-bg-scale:'.($effects['scale'] / 100).';';
    $css .= '--atf-bg-size:'.$effects['fit'].';--atf-bg-repeat:'.$effects['repeat'].';';
    $css .= '--atf-bg-placement:'.($effects['attachment'] === 'fixed' ? 'fixed' : 'absolute').';';
    if ($effects['attachment'] === 'scroll' && $effects['repeat'] === 'repeat') $css .= '--atf-bg-page-height:100%;';
    return $css;
}

function af_atf_background_layer(string $class = ''): string
{
    static $grainStyle;
    $grainStyle ??= htmlspecialchars_uni('--atf-bg-grain-image:'.af_atf_background_css_url(
        af_asset_build_url('/inc/plugins/advancedfunctionality/addons/adaptivethemeframework/assets/film-grain.png')
    ));
    return '<div class="atf-background-layer'.($class !== '' ? ' '.$class : '').'" aria-hidden="true">'
        .'<span class="atf-background-layer__shade"></span><span class="atf-background-layer__tint"></span>'
        .'<span class="atf-background-layer__grain" style="'.$grainStyle.'"></span></div>';
}
