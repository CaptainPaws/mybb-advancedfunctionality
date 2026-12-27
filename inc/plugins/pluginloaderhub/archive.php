<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) {
    die('No direct access');
}

final class PLHub_Archive
{
    public static function limits(): array
    {
        global $mybb;
        $config = $mybb->config['pluginloaderhub']['limits'] ?? [];
        $defaults = ['zip' => 32 << 20, 'expanded' => 128 << 20, 'file' => 32 << 20, 'entries' => 3000, 'ratio' => 200];
        foreach ($defaults as $name => $value) {
            if (isset($config[$name]) && is_int($config[$name]) && $config[$name] > 0) {
                $defaults[$name] = min($config[$name], $value * 4);
            }
        }
        return $defaults;
    }

    public static function stage(PLHub_Storage $store, string $id, string $zipPath): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('ZIP_UNAVAILABLE');
        }
        $limits = self::limits();
        $bytes = filesize($zipPath);
        if ($bytes === false || $bytes < 22 || $bytes > $limits['zip']) {
            throw new RuntimeException('ZIP_SIZE');
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('ZIP_INVALID');
        }
        try {
            [$entries, $expanded] = self::inventory($zip, $limits, $bytes);
            $store->space($store->root, $expanded);
            $relative = 'staging/'.$id;
            $stage = $store->path($relative);
            PLHub_Storage::mkdir($stage, 0700);
            try {
                foreach ($entries as $path => &$entry) {
                    $target = $stage.'/'.$path;
                    PLHub_Storage::parents($stage, dirname($target), 0700);
                    $entry['hash'] = self::extract($zip, $entry, $target);
                }
                unset($entry);
                return self::payload($entries, $stage) + ['bytes' => $bytes, 'expanded' => $expanded];
            } catch (Throwable $error) {
                $store->removeTree($relative);
                throw $error;
            }
        } finally {
            $zip->close();
        }
    }

    private static function inventory(ZipArchive $zip, array $limits, int $bytes): array
    {
        if ($zip->numFiles < 1 || $zip->numFiles > $limits['entries']) {
            throw new RuntimeException('ZIP_ENTRIES');
        }
        $paths = $entries = [];
        $expanded = $compressed = 0;
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $stat = $zip->statIndex($index, ZipArchive::FL_UNCHANGED);
            if ($stat === false || $stat['encryption_method'] !== ZipArchive::EM_NONE) {
                throw new RuntimeException('ZIP_ENTRY');
            }
            $name = str_replace('\\', '/', $stat['name']);
            $isDirectory = str_ends_with($name, '/');
            $path = PLHub_Storage::relative($isDirectory ? substr($name, 0, -1) : $name);
            if (!$zip->getExternalAttributesIndex($index, $system, $attributes)) {
                throw new RuntimeException('ZIP_ENTRY');
            }
            $type = $system === ZipArchive::OPSYS_UNIX ? ($attributes >> 16) & 0170000 : 0;
            if (!in_array($type, [0, $isDirectory ? 0040000 : 0100000], true)) {
                throw new RuntimeException('ZIP_FILE_TYPE');
            }
            $key = strtolower($path);
            if (isset($paths[$key])) {
                throw new RuntimeException('ZIP_DUPLICATE');
            }
            $paths[$key] = [$path, $isDirectory];
            if ($isDirectory) {
                if ($stat['size'] !== 0) {
                    throw new RuntimeException('ZIP_ENTRY');
                }
                continue;
            }
            if (preg_match('/\.(zip|rar|7z|tar|gz|bz2|xz|phar|tgz|zst|jar|apk|iso)$/iD', $path)) {
                throw new RuntimeException('ZIP_NESTED');
            }
            $size = $stat['size'];
            $packed = $stat['comp_size'];
            if ($size < 0 || $size > $limits['file'] || $packed < 0 || $packed > $bytes
                || $size > max(1, $packed) * $limits['ratio']) {
                throw new RuntimeException('ZIP_ENTRY_SIZE');
            }
            $expanded += $size;
            $compressed += $packed;
            if ($expanded > $limits['expanded'] || $compressed > $bytes) {
                throw new RuntimeException('ZIP_EXPANDED_SIZE');
            }
            $entries[$path] = ['original' => $stat['name'], 'size' => $size, 'crc' => $stat['crc']];
        }
        $parents = [];
        foreach ($paths as [$path]) {
            $parent = dirname($path);
            while ($parent !== '.') {
                $key = strtolower($parent);
                if ((isset($paths[$key]) && $paths[$key] !== [$parent, true])
                    || (isset($parents[$key]) && $parents[$key] !== $parent)) {
                    throw new RuntimeException('ZIP_DUPLICATE');
                }
                $parents[$key] = $parent;
                $parent = dirname($parent);
            }
        }
        if (!$entries) {
            throw new RuntimeException('ZIP_ENTRIES');
        }
        return [$entries, $expanded];
    }

    private static function extract(ZipArchive $zip, array $entry, string $target): string
    {
        $input = $zip->getStream($entry['original']);
        if ($input === false) {
            throw new RuntimeException('ZIP_ENTRY_READ');
        }
        $output = fopen($target, 'xb');
        if ($output === false) {
            fclose($input);
            throw new RuntimeException('FILE_WRITE');
        }
        try {
            if (!chmod($target, 0600)
                || stream_copy_to_stream($input, $output, $entry['size'] + 1) !== $entry['size']
                || !fflush($output) || !fsync($output)) {
                throw new RuntimeException('ZIP_ENTRY_READ');
            }
        } finally {
            fclose($input);
            fclose($output);
        }
        $head = file_get_contents($target, false, null, 0, 512);
        if ($head === false) {
            throw new RuntimeException('FILE_READ');
        }
        foreach (["PK\x03\x04", "PK\x05\x06", "7z\xbc\xaf\x27\x1c", "Rar!\x1a\x07", "\x1f\x8b", "BZh", "\xfd7zXZ\0"] as $signature) {
            if (str_starts_with($head, $signature)) {
                throw new RuntimeException('ZIP_NESTED');
            }
        }
        if (substr($head, 257, 5) === 'ustar') {
            throw new RuntimeException('ZIP_NESTED');
        }
        if (hash_file('crc32b', $target) !== sprintf('%08x', $entry['crc'])) {
            throw new RuntimeException('ZIP_CRC');
        }
        $digest = PLHub_Storage::digest($target);
        if ($digest === null) {
            throw new RuntimeException('FILE_READ');
        }
        return $digest;
    }

    /** Record the uploaded layout without executing any of its PHP. */
    private static function payload(array $entries, string $stage): array
    {
        $paths = array_keys($entries);
        $prefix = '';
        $roots = ['inc', 'admin', 'jscripts', 'images', 'uploads', 'root'];
        $meaningful = static fn(string $path): bool => !self::document($path);
        for ($level = 0; $level < 2; ++$level) {
            $remaining = array_values(array_filter($paths, $meaningful));
            $first = explode('/', $remaining[0] ?? '', 2);
            if (count($first) !== 2 || in_array(strtolower($first[0]), $roots, true)) {
                break;
            }
            $candidate = $first[0].'/';
            if (array_filter($remaining, static fn(string $path): bool => !str_starts_with($path, $candidate))) {
                break;
            }
            $prefix .= $candidate;
            $paths = array_map(static fn(string $path): string => substr($path, strlen($candidate)),
                array_values(array_filter($paths, static fn(string $path): bool => str_starts_with($path, $candidate))));
        }
        $files = $documents = $plugins = [];
        $declaration = [];
        $hasDeclaration = false;
        $single = count(array_filter($paths, $meaningful)) === 1;
        foreach ($entries as $path => $entry) {
            if (self::document($path)) {
                $documents[$path] = ['size' => $entry['size'], 'hash' => $entry['hash']];
                if (strtolower(basename($path)) === 'pluginloaderhub.json') {
                    if ($hasDeclaration || $entry['size'] > 32768) {
                        throw new RuntimeException('PACKAGE_METADATA');
                    }
                    $hasDeclaration = true;
                    $declaration = self::declaration($stage.'/'.$path);
                }
                continue;
            }
            if (!str_starts_with($path, $prefix)) {
                throw new RuntimeException('PACKAGE_LAYOUT');
            }
            $destination = substr($path, strlen($prefix));
            if (str_starts_with($destination, 'root/')) {
                $destination = substr($destination, 5);
            }
            if ($single && preg_match('/\A([a-zA-Z0-9_]+)\.php\z/', $destination, $match)
                && self::pluginInfo($stage.'/'.$path, $match[1]) !== null) {
                $destination = 'inc/plugins/'.$destination;
            }
            if (isset($files[strtolower($destination)])) {
                throw new RuntimeException('ZIP_DUPLICATE');
            }
            $files[strtolower($destination)] = [
                'path' => $destination, 'source' => $path, 'size' => $entry['size'], 'hash' => $entry['hash'],
            ];
            if (preg_match('~\Ainc/plugins/([a-zA-Z0-9_]+)\.php\z~D', $destination, $match)) {
                $plugins[strtolower($match[1])] = self::pluginInfo($stage.'/'.$path, $match[1]);
            }
        }
        if (!$files || !array_filter($plugins, static fn(?array $metadata): bool => $metadata !== null)) {
            throw new RuntimeException('PACKAGE_NO_PLUGIN');
        }
        ksort($files);
        ksort($plugins);
        return ['prefix' => $prefix, 'files' => array_values($files), 'plugins' => $plugins,
            'documents' => $documents, 'declaration' => $declaration];
    }

    private static function document(string $path): bool
    {
        return (bool)preg_match('~(?:^|/)(?:(?:readme|license|licence|copying|changelog|install|credits)(?:\.[a-z0-9]+)?|pluginloaderhub\.json)$|(?:^|/)(?:docs|documentation)/[^/]+$~iD', $path)
            && !preg_match('/\.(?:php[0-9]*|phtml|phar|cgi)$/iD', $path);
    }

    private static function declaration(string $path): array
    {
        $body = file_get_contents($path);
        if ($body === false) {
            throw new RuntimeException('PACKAGE_METADATA');
        }
        $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new RuntimeException('PACKAGE_METADATA');
        }
        foreach (['name', 'version', 'source', 'php', 'mybb', 'pluginlibrary'] as $key) {
            if (isset($data[$key]) && (!is_string($data[$key]) || strlen($data[$key]) > 200)) {
                throw new RuntimeException('PACKAGE_METADATA');
            }
        }
        foreach (['extensions', 'plugins'] as $key) {
            if (!isset($data[$key])) {
                continue;
            }
            if (!is_array($data[$key]) || !array_is_list($data[$key]) || count($data[$key]) > 40) {
                throw new RuntimeException('PACKAGE_METADATA');
            }
            foreach ($data[$key] as $value) {
                if (!is_string($value) || !preg_match('/\A[a-z0-9_ -]{1,64}\z/iD', $value)) {
                    throw new RuntimeException('PACKAGE_METADATA');
                }
            }
        }
        return array_intersect_key($data, array_flip(['name', 'version', 'source', 'php', 'mybb', 'pluginlibrary', 'extensions', 'plugins']));
    }

    public static function pluginInfo(string $path, string $plugin): ?array
    {
        $source = file_get_contents($path, false, null, 0, 262144);
        if ($source === false) {
            return null;
        }
        $tokens = array_values(array_filter(token_get_all($source), static fn($token): bool =>
            !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        for ($i = 0, $count = count($tokens); $i < $count - 1; ++$i) {
            if (($tokens[$i][0] ?? null) !== T_FUNCTION
                || strcasecmp((string)($tokens[$i + 1][1] ?? ''), $plugin.'_info') !== 0) {
                continue;
            }
            $metadata = ['library_hint' => (bool)preg_match('~pluginlibrary\.php|\$PL\s*->~i', $source)];
            $stack = [];
            for ($i += 2; $i < $count; ++$i) {
                $token = $tokens[$i];
                if (in_array($token, ['[', '(', '{'], true)) {
                    $stack[] = $token;
                } elseif (in_array($token, [']', ')', '}'], true)) {
                    array_pop($stack);
                    if ($token === '}' && !$stack) {
                        break;
                    }
                }
                if (count($stack) !== 2 || ($token[0] ?? null) !== T_CONSTANT_ENCAPSED_STRING
                    || ($tokens[$i + 1][0] ?? null) !== T_DOUBLE_ARROW
                    || ($tokens[$i + 2][0] ?? null) !== T_CONSTANT_ENCAPSED_STRING
                    || !in_array($tokens[$i + 3] ?? null, [',', ']', ')'], true)) {
                    continue;
                }
                $key = substr($token[1], 1, -1);
                if (in_array($key, ['name', 'version', 'compatibility'], true)) {
                    $value = substr($tokens[$i + 2][1], 1, -1);
                    if (strlen($value) <= 200 && !str_contains($value, '\\')) {
                        $metadata[$key] = $value;
                    }
                }
            }
            return $metadata;
        }
        return null;
    }
}
