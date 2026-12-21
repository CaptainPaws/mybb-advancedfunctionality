<?php
declare(strict_types=1);

namespace ATF\Packages;

use ATF\Build\Compiler;
use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class LibraryRestore
{
    private const POLICIES = ['presets'=>['default'], 'backgrounds'=>['default','stock','enabled','allow_none']];

    public static function assets(array $record): array
    {
        $files = [];
        foreach (['image','thumbnail','original'] as $key) {
            $path = $record[$key] ?? '';
            if ($path === '') continue;
            if (!is_string($path)) throw new DomainException('atf.library_asset');
            $file = null;
            if ($key === 'original' && af_atf_background_original_path($path)) {
                $root = realpath(MYBB_ROOT);
                $base = $root.'/uploads/af_atf_backgrounds/';
                $resolved = realpath($root.'/'.$path);
                if ($root && $resolved && str_starts_with($resolved,$base) && is_file($resolved)) $file = $resolved;
            } elseif ($key !== 'original') {
                $file = af_atf_background_file($path);
            }
            $length = $file ? filesize($file) : false;
            if ($length === false || $length < 1 || $length > 67108864) throw new DomainException('atf.library_asset');
            $hash = hash_file('sha256',$file);
            if (!$hash) throw new DomainException('atf.library_asset');
            $files[$path] = $hash;
        }
        return $files;
    }

    public static function plan(array $backup,array $digests = []): array
    {
        $diff = $states = $versions = [];
        foreach (self::POLICIES as $kind=>$fields) {
            if (!isset($backup[$kind])) continue;
            $candidate = $backup[$kind];
            if (!is_array($candidate) || count($candidate['records'] ?? []) > 512) throw new DomainException('atf.backup_library');
            $state = af_atf_config_library($kind,true);
            if ($state['migration'] !== 'ready' || $state['issues'] || !is_string($state['revision'])) {
                throw new DomainException('atf.backup_library');
            }
            $states[$kind] = $state;
            $versions[$kind] = [$state['revision'],array_column($state['rows'],'revision')];
            $normalize = $kind === 'presets' ? 'af_atf_normalize_preset_library' : 'af_atf_normalize_background_library';
            if (Compiler::canonicalJson($normalize([],$candidate)) !== Compiler::canonicalJson($candidate)) {
                throw new DomainException('atf.backup_library');
            }
            $sections = [
                'policy'=>[$fields,$state['library'],$candidate],
                'records'=>[array_keys($candidate['records']),$state['library']['records'],$candidate['records']],
            ];
            foreach ($sections as $section=>[$keys,$current,$saved]) {
                foreach ($keys as $key) {
                    $next = $saved[$key];
                    $existing = $current[$key] ?? null;
                    if (Compiler::canonicalJson($existing) === Compiler::canonicalJson($next)) continue;
                    $error = '';
                    try {
                        $files = $kind === 'backgrounds' && is_array($next) ? self::assets($next) : [];
                        foreach ($files as $path=>$hash) {
                            if (isset($digests[$path]) ? !hash_equals($digests[$path],$hash)
                                : !in_array($path,array_intersect_key((array)$existing,array_flip(['image','thumbnail','original'])),true)) {
                                throw new DomainException('atf.library_asset');
                            }
                        }
                    } catch (DomainException $failure) {
                        $files = [];
                        $error = $failure->getMessage();
                    }
                    $selection = hash('sha256',Compiler::canonicalJson([$kind,$section,$key]));
                    $diff[$selection] = compact('kind','section','key','existing','next','files','error');
                }
            }
        }
        return ['hash'=>hash('sha256',Compiler::canonicalJson([$versions,$diff])),'diff'=>$diff,'states'=>$states];
    }

    public static function apply(object $db,int $operation,array $backup,array $digests,string $expected,array $selection): void
    {
        af_atf_config_store('config')->transaction(static function () use ($db,$operation,$backup,$digests,$expected,$selection): void {
            $plan = self::plan($backup,$digests);
            if (!hash_equals($expected,$plan['hash']) || !$selection || !array_is_list($selection)) {
                throw new DomainException('atf.package_plan_changed');
            }
            $libraries = [];
            foreach ($selection as $id) {
                if (!is_string($id) || !isset($plan['diff'][$id]) || $plan['diff'][$id]['error'] !== '') {
                    throw new DomainException('atf.package_plan_changed');
                }
                $change = $plan['diff'][$id];
                $kind = $change['kind'];
                $libraries[$kind] ??= $plan['states'][$kind]['library'];
                if ($change['section'] === 'policy') $libraries[$kind][$change['key']] = $change['next'];
                else $libraries[$kind]['records'][$change['key']] = $change['next'];
            }
            foreach ($libraries as $kind=>$library) {
                $normalize = $kind === 'presets' ? 'af_atf_normalize_preset_library' : 'af_atf_normalize_background_library';
                if (Compiler::canonicalJson($normalize([],$library)) !== Compiler::canonicalJson($library)
                    || ($kind === 'backgrounds' && !in_array($library['default'],['default','none'],true)
                        && empty($library['records'][$library['default']]['enabled']))) {
                    throw new DomainException('atf.backup_library');
                }
                af_atf_config_save($kind,$plan['states'][$kind],$library,true);
            }
            PackageJobs::result($db,$operation,null,['restoreHash'=>$expected,'applied'=>$selection,'libraries'=>array_keys($libraries)]);
        });
    }
}
