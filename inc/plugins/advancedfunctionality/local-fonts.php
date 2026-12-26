<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

/** AE owns the files. Consumers need neither the editor bootstrap nor its settings. */
final class AF_LocalFonts
{
    public const EXTENSIONS = ['woff2', 'woff', 'ttf', 'otf'];

    public static function directory(): string
    {
        return __DIR__.'/addons/advancededitor/assets/fonts/';
    }

    private static function meta(string $filenameBase): array {
        $s = strtolower($filenameBase);

        $style = (strpos($s, 'italic') !== false) ? 'italic' : 'normal';

        $weight = 400;
        if (strpos($s, 'thin') !== false) $weight = 100;
        elseif (strpos($s, 'extralight') !== false || strpos($s, 'ultralight') !== false) $weight = 200;
        elseif (strpos($s, 'light') !== false) $weight = 300;
        elseif (strpos($s, 'regular') !== false || strpos($s, 'book') !== false) $weight = 400;
        elseif (strpos($s, 'medium') !== false) $weight = 500;
        elseif (strpos($s, 'semibold') !== false || strpos($s, 'demibold') !== false) $weight = 600;
        elseif (strpos($s, 'bold') !== false) $weight = 700;
        elseif (strpos($s, 'extrabold') !== false || strpos($s, 'ultrabold') !== false) $weight = 800;
        elseif (strpos($s, 'black') !== false || strpos($s, 'heavy') !== false) $weight = 900;

        if (preg_match('~\b([1-9]00)\b~', $s, $m)) {
            $w = (int)$m[1];
            if ($w >= 100 && $w <= 900) $weight = $w;
        }

        return ['weight' => $weight, 'style' => $style];
    }

    public static function family(string $filenameBase): string {
        // "Roboto-Bold" -> "Roboto", "Inter_Regular" -> "Inter"
        $family = $filenameBase;
        if (preg_match('~^([^-_]+)[-_]~', $filenameBase, $m)) {
            $family = $m[1];
        }
        $family = trim($family);
        if ($family === '') $family = 'CustomFont';
        return $family;
    }

    public static function files(): Generator
    {
        $fontsDirAbs = self::directory();
        $allowedExt = self::EXTENSIONS;
        if (is_link(rtrim($fontsDirAbs, "/")) || !is_dir($fontsDirAbs)) return;

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($fontsDirAbs, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($it as $file) {
            /** @var SplFileInfo $file */
            if ($file->isLink() || !$file->isFile()) continue;

            $abs = $file->getPathname();
            $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) continue;

            $rel = str_replace('\\', '/', substr($abs, strlen($fontsDirAbs)));
            $rel = ltrim($rel, '/');
            if (str_contains($rel, '..') || !preg_match('/^[^\p{Cc}]+$/uD', $rel)) continue;

            yield ['abs' => $abs, 'rel' => $rel, 'ext' => $ext];
        }
    }

    public static function rows(): array
    {
        $rows = [];
        foreach (self::files() as $file) {
            ['abs' => $abs, 'rel' => $rel, 'ext' => $ext] = $file;
            $base = pathinfo($abs, PATHINFO_FILENAME);
            $family = self::family($base);
            $meta = self::meta($base);

            $rows[] = [
                'abs'    => $abs,
                'rel'    => $rel,
                'name'   => basename($abs),
                'ext'    => $ext,
                'size'   => (int)@filesize($abs),
                'family' => $family,
                'weight' => (int)$meta['weight'],
                'style'  => (string)$meta['style'],
                'mtime'  => (int)@filemtime($abs),
            ];
        }

        usort($rows, function($a, $b) {
            $c = strcasecmp((string)$a['family'], (string)$b['family']);
            if ($c !== 0) return $c;
            return strcasecmp($a['name'], $b['name']) ?: strcmp($a['rel'], $b['rel']);
        });

        return $rows;
    }

    /** Cheap container check only. No assertion about glyphs, licensing or browser safety. */
    public static function matchesHeader(string $path, string $ext): bool
    {
        $size = @filesize($path);
        if (!$size || $size < 12 || $size > 25 * 1024 * 1024 || is_link($path)) {
            return false;
        }
        $header = @file_get_contents($path, false, null, 0, 48);
        if (!is_string($header) || strlen($header) < 12) return false;
        $magic = substr($header, 0, 4);
        if ($ext === 'woff' || $ext === 'woff2') {
            $v2 = $ext === 'woff2';
            $minimum = $v2 ? 48 : 44;
            if ($magic !== ($v2 ? 'wOF2' : 'wOFF') || strlen($header) < $minimum) return false;
            $info = unpack('Nlength/ntables/nreserved/Nexpanded', $header, 8);
            return $info['length'] === $size && $info['reserved'] === 0 && $info['tables'] > 0
                && $info['expanded'] >= 12 + 16 * $info['tables']
                && $size > $minimum + ($v2 ? 2 : 20) * $info['tables'];
        }
        $tables = unpack('n', $header, 4)[1];
        return $tables > 0 && $size > 12 + 16 * $tables
            && (($ext === 'ttf' && in_array($magic, ["\x00\x01\x00\x00", 'true'], true))
                || ($ext === 'otf' && $magic === 'OTTO'));
    }

    public static function id(string $relative): string
    {
        return hash('sha256', 'advancededitor/fonts/'.$relative);
    }

    /** Serialize reference changes and deletion on the same MySQL writer. */
    public static function locked(object $db, callable $operation): mixed
    {
        $key = hash('sha256', TABLE_PREFIX.'af_local_fonts');
        $query = $db->write_query("SELECT GET_LOCK('{$key}', 3) AS acquired", true);
        if (!$query || (int)$db->fetch_field($query, 'acquired') !== 1) {
            throw new RuntimeException('af.font_busy');
        }
        try {
            return $operation();
        } finally {
            $db->write_query("SELECT RELEASE_LOCK('{$key}')", true);
        }
    }

    /** Add newly validated bytes to the existing catalog. Never replace an installed face. */
    public static function installPortable(object $db, string $name, string $bytes, string $digest, ?bool &$created = null): string
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{0,95}\.(woff2?|ttf|otf)$/D',$name)
            || strlen($bytes)>2097152 || !hash_equals($digest,hash('sha256',$bytes))) {
            throw new DomainException('atf.package_font_name');
        }
        $created = false;
        return self::locked($db, static function () use ($name,$bytes,$digest,&$created): string {
            $dir = rtrim(self::directory(),'/');
            if (!is_dir($dir) || is_link($dir) || realpath($dir) !== $dir) throw new DomainException('atf.font_directory');
            $target = $dir.'/'.$name;
            if (is_file($target) && !is_link($target) && hash_file('sha256',$target) === $digest) return self::id($name);
            if (file_exists($target) || is_link($target)) {
                // Keep the provider filename semantics. A conflicting filename needs operator resolution.
                throw new DomainException('atf.package_font_conflict');
            }
            $temporary = $dir.'/.atf-'.bin2hex(random_bytes(16));
            $file = fopen($temporary,'xb');
            if (!$file) throw new RuntimeException('atf.font_write');
            try {
                if (!chmod($temporary,0600) || fwrite($file,$bytes) !== strlen($bytes) || !fflush($file)
                    || !fsync($file) || !self::matchesHeader($temporary,pathinfo($name,PATHINFO_EXTENSION))
                    || !chmod($temporary,0644) || !link($temporary,$target)) throw new RuntimeException('atf.font_write');
            } finally {
                fclose($file);
                unlink($temporary);
            }
            $created = true;
            return self::id($name);
        });
    }

    public static function remove(object $db, string $relative): void
    {
        self::locked($db, static function () use ($db, $relative) {
            $id = self::id($relative);
            foreach (self::rows() as $row) {
                if ($row['rel'] !== $relative) continue;
                // Consult retained drafts, snapshots and history even after Studio deactivation.
                $table = TABLE_PREFIX.'af_atf_family_revisions';
                $exists = $db->write_query("SELECT COUNT(*) AS n FROM information_schema.tables
                    WHERE table_schema=DATABASE() AND table_name='".$db->escape_string($table)."'", true);
                if (!$exists) throw new RuntimeException('af.font_dependencies');
                $count = $db->fetch_field($exists, 'n');
                if ((string)$count === '1') {
                    $query = $db->write_query("SELECT COUNT(*) AS n FROM {$table}
                        WHERE JSON_SEARCH(config_json,'one','{$id}',NULL,'$.defaults.fonts.*.id') IS NOT NULL", true);
                    if (!$query || (string)$db->fetch_field($query, 'n') !== '0') {
                        throw new RuntimeException('af.font_in_use');
                    }
                } elseif ((string)$count !== '0') {
                    throw new RuntimeException('af.font_dependencies');
                }
                $revisions = TABLE_PREFIX.'af_atf_resource_revisions';
                $exists = $db->write_query("SELECT COUNT(*) AS n FROM information_schema.tables
                    WHERE table_schema=DATABASE() AND table_name='".$db->escape_string($revisions)."'", true);
                if (!$exists) throw new RuntimeException('af.font_dependencies');
                $count = (string)$db->fetch_field($exists,'n');
                if ($count === '1') {
                    $query = $db->write_query("SELECT COUNT(*) AS n FROM {$revisions}
                        WHERE JSON_UNQUOTE(JSON_EXTRACT(passport_json,'$.font.id'))='{$id}'",true);
                    if (!$query || (string)$db->fetch_field($query,'n') !== '0') {
                        throw new RuntimeException('af.font_in_use');
                    }
                } elseif ($count !== '0') throw new RuntimeException('af.font_dependencies');
                $root = realpath(self::directory());
                if (!$root || is_link($row['abs']) || realpath($row['abs']) !== $root.DIRECTORY_SEPARATOR
                    .str_replace('/', DIRECTORY_SEPARATOR, $relative) || !@unlink($row['abs'])) {
                    throw new RuntimeException('af.font_delete');
                }
                return;
            }
            throw new RuntimeException('af.font_missing');
        });
    }
}
