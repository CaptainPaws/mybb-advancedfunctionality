<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

/** Keep the operation and a fixed reason. PHP warnings can include host paths and configuration values. */
function af_fastnews_dependency_probe(string $operation, callable $probe, array &$warnings): mixed
{
    set_error_handler(static function (int $level, string $message) use ($operation, &$warnings): bool {
        $reason = match (true) {
            str_contains($message, 'open_basedir restriction') => 'basedir',
            str_contains($message, 'Permission denied'), str_contains($message, 'Operation not permitted') => 'denied',
            str_contains($message, 'No such file or directory') => 'missing',
            str_contains($message, 'Not a directory') => 'not_dir',
            str_contains($message, 'Too many levels of symbolic links') => 'links',
            default => 'other',
        };
        $warnings[$operation][$reason] = true;
        return true;
    }, E_WARNING);
    try {
        return $probe();
    } finally {
        restore_error_handler();
    }
}

/** Present a canonical path only when it stays inside the canonical MyBB root. */
function af_fastnews_dependency_relative(string|false $path, string|false $root): string|false
{
    if ($path === false) return false;
    $prefix = $root === false ? '' : rtrim(str_replace('\\', '/', $root), '/').'/';
    $path = str_replace('\\', '/', $path);
    return $prefix !== '' && str_starts_with($path, $prefix)
        ? substr($path, strlen($prefix)) : af_fastnews_lang('diag_fs_outside');
}

function af_fastnews_dependency_file(string $path, string $base, string|false $root): array
{
    $warnings = [];
    $resolved = af_fastnews_dependency_probe('realpath()', static fn() => realpath($path), $warnings);
    $stat = af_fastnews_dependency_probe('stat()', static fn() => stat($path), $warnings);
    $report = [
        'file_exists()' => af_fastnews_dependency_probe('file_exists()', static fn() => file_exists($path), $warnings),
        'is_file()' => af_fastnews_dependency_probe('is_file()', static fn() => is_file($path), $warnings),
        'is_readable()' => af_fastnews_dependency_probe('is_readable()', static fn() => is_readable($path), $warnings),
        'realpath()' => af_fastnews_dependency_relative($resolved, $root),
        'is_link()' => af_fastnews_dependency_probe('is_link()', static fn() => is_link($path), $warnings),
        'fileperms()' => $stat === false ? false : sprintf('%04o', $stat['mode'] & 07777),
        'size' => $stat['size'] ?? null,
        'mtime' => isset($stat['mtime']) ? my_date('Y-m-d H:i:s', $stat['mtime']) : null,
        'SHA-256' => null,
    ];

    $dir = dirname($path);
    $expected = basename($path);
    $parents = [];
    while (true) {
        $label = $dir === $base ? '.' : substr($dir, strlen($base) + 1);
        $isDir = af_fastnews_dependency_probe($label.' / is_dir()', static fn() => is_dir($dir), $warnings);
        $entries = $isDir ? af_fastnews_dependency_probe($label.' / scandir()', static fn() => scandir($dir), $warnings) : false;
        $case = $entries === false ? null : array_values(array_filter($entries,
            static fn(string $entry): bool => strcasecmp($entry, $expected) === 0));
        $parents[$label] = [
            'is_dir()' => $isDir,
            'is_readable()' => af_fastnews_dependency_probe($label.' / is_readable()', static fn() => is_readable($dir), $warnings),
            'is_executable()' => af_fastnews_dependency_probe($label.' / is_executable()', static fn() => is_executable($dir), $warnings),
            'scandir()' => $entries !== false,
            'expected' => $expected,
            'matches' => $case,
        ];
        if ($dir === $base || !str_starts_with($dir, $base.'/')) break;
        $expected = basename($dir);
        $dir = dirname($dir);
    }

    // Never open a known special file, which could block the request.
    $report['fopen()'] = null;
    if (!$report['file_exists()'] || $report['is_file()']) {
        $stream = af_fastnews_dependency_probe('fopen()', static fn() => fopen($path, 'rb'), $warnings);
        $report['fopen()'] = $stream !== false;
        if ($stream !== false) {
            try {
                $stat = af_fastnews_dependency_probe('fstat()', static fn() => fstat($stream), $warnings);
                if ($stat && ($stat['mode'] & 0170000) === 0100000) {
                    $hash = hash_init('sha256');
                    $bytes = af_fastnews_dependency_probe('SHA-256', static fn() => hash_update_stream($hash, $stream), $warnings);
                    $report['SHA-256'] = $bytes === $stat['size'] ? hash_final($hash) : null;
                }
            } finally {
                fclose($stream);
            }
        }
    }
    return [$resolved, $report, $parents, $warnings];
}

function af_fastnews_dependency_report(): array
{
    $components = [
        'adaptivethemeframework/header-grid.php', 'adaptivethemeframework/header-zones.php',
        'adaptivethemeframework/header-logo.php', 'adaptivethemeframework/header-settings.php',
        'adaptivethemeframework/visual-families.php', 'adaptivethemeframework/adaptivethemeframework.php',
        'adaptivethemeframework/admin.php', 'adaptivethemeframework/admin-background-effects.php',
        'fastnews/header-panel-render.php',
    ];
    $warnings = [];
    $loader = (new ReflectionFunction('af_forum_header_require'))->getFileName();
    $loader = str_replace('\\', '/', $loader);
    $loaderBase = dirname($loader, 4);
    $mybbBase = rtrim(str_replace('\\', '/', MYBB_ROOT), '/');
    $root = af_fastnews_dependency_probe('realpath(MYBB_ROOT)', static fn() => realpath($mybbBase), $warnings);
    $diskLoader = af_fastnews_dependency_probe('forum-header.php', static fn() => file_get_contents($loader), $warnings);
    $diskRevision = is_string($diskLoader) && preg_match("/const AF_FORUM_HEADER_LOADER_REVISION = '(AFN-[0-9A-Z.-]+)'/", $diskLoader, $match)
        ? $match[1] : null;
    $runtimeRevision = defined('AF_FORUM_HEADER_LOADER_REVISION') ? constant('AF_FORUM_HEADER_LOADER_REVISION') : null;
    $opcache = function_exists('opcache_get_status')
        ? af_fastnews_dependency_probe('OPcache', static fn() => opcache_get_status(false), $warnings) : false;
    $cachedPaths = realpath_cache_get();
    $environment = [
        'diag_date' => my_date('Y-m-d H:i:s', time()),
        'PHP_VERSION' => PHP_VERSION,
        'PHP_SAPI' => PHP_SAPI,
        'open_basedir' => (string)ini_get('open_basedir') !== '',
        'opcache_loaded' => extension_loaded('Zend OPcache'),
        'opcache_enabled' => is_array($opcache) ? ($opcache['opcache_enabled'] ?? null) : null,
        'opcache.enable' => ini_get('opcache.enable'),
        'opcache.validate_timestamps' => ini_get('opcache.validate_timestamps'),
        'opcache.revalidate_freq' => ini_get('opcache.revalidate_freq'),
        'forum-header.php / OPcache' => function_exists('opcache_is_script_cached')
            ? af_fastnews_dependency_probe('OPcache', static fn() => opcache_is_script_cached($loader), $warnings) : null,
        'realpath_entries' => count($cachedPaths),
        'realpath_cache_size()' => realpath_cache_size(),
        'realpath_cache_size' => ini_get('realpath_cache_size'),
        'realpath_cache_ttl' => ini_get('realpath_cache_ttl'),
        'loader_runtime' => $runtimeRevision,
        'loader_disk' => $diskRevision,
        'loader_matches' => $diskRevision !== null ? $diskRevision === $runtimeRevision : null,
    ];
    $versions = array_column(af_discover_addons(), 'version', 'id');
    $out = [af_fastnews_lang('diag_fs_environment'), ...af_fastnews_dependency_values($environment),
        ...af_fastnews_dependency_warnings($warnings)];

    foreach ($components as $component) {
        $relative = 'inc/plugins/advancedfunctionality/addons/'.$component;
        $primary = function_exists('af_forum_header_dependency_path')
            ? af_forum_header_dependency_path($component) : dirname($loader).'/addons/'.$component;
        $primary = str_replace('\\', '/', $primary);
        $secondary = $mybbBase.'/'.$relative;
        $first = af_fastnews_dependency_file($primary, $loaderBase, $root);
        $second = $secondary === $primary ? $first : af_fastnews_dependency_file($secondary, $mybbBase, $root);
        $out[] = '';
        $out[] = $relative;
        $out = array_merge($out, af_fastnews_dependency_values([
            'manifest_version' => $versions[explode('/', $component, 2)[0]] ?? null,
            'paths_match' => $primary === $secondary,
            '__DIR__ / realpath_cache_get()' => isset($cachedPaths[$primary]),
            'MYBB_ROOT / realpath_cache_get()' => isset($cachedPaths[$secondary]),
            'realpaths_match' => $first[0] !== false && $second[0] !== false ? $first[0] === $second[0] : null,
        ]));
        foreach (['__DIR__' => $first, 'MYBB_ROOT' => $second] as $origin => [, $file, $parents, $warnings]) {
            $out[] = $origin.' → '.($origin === '__DIR__' ? 'addons/'.$component : $relative);
            array_push($out, ...af_fastnews_dependency_values($file), ...af_fastnews_dependency_warnings($warnings));
            foreach ($parents as $dir => $checks) {
                $out[] = './'.ltrim($dir, './').'/';
                array_push($out, ...af_fastnews_dependency_values($checks));
            }
        }
    }
    return $out;
}

function af_fastnews_dependency_values(array $values): array
{
    $lines = [];
    foreach ($values as $key => $value) {
        $label = $key === 'diag_date' ? af_fastnews_lang($key) : $key;
        if (in_array($key, ['opcache_loaded', 'opcache_enabled', 'realpath_entries', 'loader_runtime', 'loader_disk', 'loader_matches',
            'size', 'mtime', 'expected', 'matches', 'manifest_version', 'paths_match', 'realpaths_match'], true)) {
            $label = af_fastnews_lang('diag_fs_'.$key);
        }
        $lines[] = $label.' = '.match (true) {
            $value === null => '—',
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE),
            default => (string)$value,
        };
    }
    return $lines;
}

function af_fastnews_dependency_warnings(array $warnings): array
{
    $lines = [];
    foreach ($warnings as $operation => $reasons) {
        foreach (array_keys($reasons) as $reason) {
            $lines[] = $operation.' · '.af_fastnews_lang('diag_fs_warning_'.$reason);
        }
    }
    return $lines;
}
