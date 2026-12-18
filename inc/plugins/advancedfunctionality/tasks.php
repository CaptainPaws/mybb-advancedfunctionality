<?php
if (!defined('IN_MYBB')) die('No direct access');

/** The scheduler can load an installed script while AF itself is inactive. */
function af_task_runtime_available(string $owner): bool
{
    global $cache;
    $plugins = $cache->read('plugins');
    if (!isset($plugins['active'][AF_PLUGIN_ID])) return false;
    if ($owner === AF_PLUGIN_ID) return true;
    if (!af_is_addon_enabled($owner)) return false;

    return is_readable(AF_Admin::addonBootstrap($owner) ?? '');
}

final class AF_Task_Sync_Failure extends RuntimeException {}

final class AF_Task_Manager
{
    public static function sync(string $operation, ?string $owner = null, bool $required = false): array
    {
        $registry = [];
        foreach (af_discover_addons() as $meta) {
            foreach ($meta['tasks'] ?? [] as $id => $task) $registry[$id][] = [$meta, $task];
        }

        $results = [];
        foreach ($registry as $id => $declarations) {
            foreach ($declarations as [$meta, $task]) {
                if ($owner !== null && $owner !== $meta['id']) continue;
                $results[$id] = self::process($operation, $meta, $id, $task, $required, count($declarations) !== 1);
            }
        }
        return $results;
    }

    public static function requireSync(string $operation, string $owner, bool $required = false): void
    {
        $failure = self::failure(self::sync($operation, $owner, $required));
        if ($failure !== null) throw new AF_Task_Sync_Failure($failure);
    }

    public static function failure(array $results): ?string
    {
        $issues = [];
        foreach ($results as $id => $result) {
            if (isset($result['reason'])) $issues[] = $id.' '.$result['status'].' ('.$result['reason'].')';
        }
        return $issues ? implode(', ', $issues) : null;
    }

    private static function process(string $operation, array $meta, string $id, array $task, bool $required, bool $duplicate): array
    {
        $owner = $meta['id'];
        $lock = null;
        try {
            if ($duplicate) throw new RuntimeException('DECLARATION_ID_CONFLICT');
            if (!preg_match('/\Aaf_[a-z0-9_]{1,47}\z/D', $id)
                || ($task['source'] ?? '') !== 'tasks/'.$id.'.php') {
                throw new RuntimeException('INVALID_DECLARATION');
            }
            $directory = MYBB_ROOT.'inc/tasks/';
            $target = $directory.$id.'.php';
            $needsTask = $operation !== 'deactivate' && ($required || af_is_addon_enabled($owner));
            if ($operation !== 'uninstall' && !$needsTask && !file_exists($target) && !is_link($target)) {
                return ['status'=>'SKIPPED'];
            }

            // Serialize AF lifecycle operations without locking the MyBB scheduler.
            $lock = @fopen(AF_CACHE.'task-sync.lock', 'c');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('SYNC_LOCK_UNAVAILABLE');

            if (!is_dir($directory) || is_link(rtrim($directory, '/'))) {
                throw new RuntimeException('TASK_DIRECTORY_UNAVAILABLE');
            }
            $status = self::reconcile($operation, $meta, $id, $task, $target, $needsTask);
            $previous = af_read_addon_lifecycle_diagnostic($owner);
            if (($previous['stage'] ?? null) === 'task_sync:'.$id) af_clear_addon_lifecycle_diagnostic($owner);
            return ['status'=>$status];
        } catch (Throwable $error) {
            $reason = $error instanceof RuntimeException && preg_match('/\A[A-Z_]+\z/D', $error->getMessage())
                ? $error->getMessage() : 'TASK_OPERATION_FAILED';
            $status = str_ends_with($reason, '_CONFLICT') ? 'CONFLICT' : 'ERROR';
            af_store_addon_lifecycle_diagnostic($owner, $operation, 'task_sync:'.$id, new RuntimeException($reason));
            return ['status'=>$status, 'reason'=>$reason];
        } finally {
            if (is_resource($lock)) fclose($lock);
        }
    }

    private static function reconcile(string $operation, array $meta, string $id, array $task, string $target, bool $needsTask): string
    {
        global $cache, $db;
        $table = $db->table_prefix.'tasks';
        $files = array_merge([$id], $task['legacy_rows'] ?? [], $task['legacy_files'] ?? []);
        $names = implode(',', array_map([self::class, 'sqlString'], array_unique($files)));
        $query = self::query("SELECT * FROM {$table} WHERE file IN ({$names}) LIMIT 2");
        $row = $db->fetch_array($query);
        if ($row && ($row['file'] !== $id || $db->fetch_array($query))) {
            throw new RuntimeException('SCHEDULER_ROW_CONFLICT');
        }

        $receipt = AF_CACHE.'task-'.$id.'.json';
        $saved = self::readOptional($receipt);
        $ownership = $saved === null ? [] : json_decode($saved, true, 512, JSON_THROW_ON_ERROR);
        if (($ownership['owner'] ?? null) !== $meta['id']) $ownership = [];
        $source = $meta['path'].$task['source'];
        $bytes = self::readOptional($source);
        if (($bytes === null || $bytes === '') && $operation !== 'uninstall') {
            throw new RuntimeException('TASK_SOURCE_MISSING');
        }
        $wanted = $bytes === null ? null : hash('sha256', $bytes);
        $installed = self::readOptional($target);
        $digest = $installed === null ? null : hash('sha256', $installed);
        if ($installed !== null && !self::ownsFile($installed, $wanted, $ownership, $task)) {
            throw new RuntimeException('TASK_FILE_CONFLICT');
        }

        // Older AAS installed the script with a task_ prefix although its DB row used the canonical name.
        $aliases = [];
        foreach ($task['legacy_files'] ?? [] as $alias) {
            $path = dirname($target).'/'.$alias.'.php';
            if (!is_link($path) && is_file($path)) {
                $legacy = self::readOptional($path);
                if ($legacy !== null && self::ownsFile($legacy, $wanted, $ownership, $task)) {
                    $aliases[$path] = hash('sha256', $legacy);
                }
            }
        }

        $labels = self::labels($meta, $task, $needsTask && $operation !== 'uninstall' && !$row);
        $knownTid = $row && (int)$row['tid'] === ($ownership['tid'] ?? 0);
        // With no executable or receipt, require the original AF metadata to
        // recover rows left behind by the old installers.
        if ($row && !$knownTid && $installed === null && !$aliases
            && !in_array([$row['title'], $row['description']], $labels['legacy'], true)) {
            throw new RuntimeException('SCHEDULER_ROW_CONFLICT');
        }

        if ($operation === 'uninstall') {
            if ($row) {
                self::ensureIdle($row);
                $tid = (int)$row['tid'];
                $cutoff = TIME_NOW - 300;
                self::query("DELETE FROM {$table} WHERE tid={$tid} AND file=".self::sqlString($id)." AND locked<={$cutoff}");
                if ($db->affected_rows() !== 1) throw new RuntimeException('TASK_RUNNING_RETRY');
            }
            if ($row || !empty($ownership['tid'])) $cache->update_tasks();
            if ($digest !== null) self::removeFile($target, $digest);
            foreach ($aliases as $path => $hash) self::removeFile($path, $hash);
            if ($saved !== null) self::removeFile($receipt, hash('sha256', $saved));
            return $row || $installed !== null || $aliases ? 'UPDATED' : 'SKIPPED';
        }

        if (!$needsTask && $installed === null) return 'SKIPPED';
        if ($needsTask && !is_readable($meta['bootstrap'] ?? '')) throw new RuntimeException('TASK_OWNER_UNAVAILABLE');
        $prepare = $task['prepare'] ?? null;
        // Atomic replacement does not change code already loaded by a running
        // task. Keep all scheduler state intact, even when replacing its file.
        if ($prepare && $needsTask && ($digest !== $wanted || !$row)) {
            require_once $meta['bootstrap'];
            $prepare();
        }

        if ($digest !== $wanted) {
            $mode = $digest === null ? 0644 : @fileperms($target);
            if ($mode === false) throw new RuntimeException('TASK_FILE_READ_FAILED');
            self::writeFile($target, $bytes, $digest, $mode & 0777);
        }
        $tid = (int)($row['tid'] ?? 0);
        if ($needsTask && !$row) {
            $tid = self::insert($table, $id, $task, $labels['current']);
        }
        if ($tid > 0 && !$knownTid) $cache->update_tasks();
        $record = ['owner'=>$meta['id'], 'tid'=>$tid, 'hash'=>$wanted];
        if ($ownership !== $record) {
            self::writeFile($receipt, json_encode($record, JSON_THROW_ON_ERROR), $saved === null ? null : hash('sha256', $saved), 0600);
        }
        foreach ($aliases as $path => $hash) self::removeFile($path, $hash);
        if (!$needsTask && $digest === $wanted && !$aliases) return 'SKIPPED';
        if ($needsTask && (!$row || $installed === null)) return 'CREATED';
        return $digest !== $wanted || $aliases ? 'UPDATED' : 'CURRENT';
    }

    private static function labels(array $meta, array $task, bool $load): array
    {
        global $lang;
        $fallback = [$task['title'], $task['description']];
        $legacy = [$fallback];
        $current = $fallback;
        if (isset($task['language'])) {
            [$title, $description] = $task['language'];
            foreach ($meta['lang'] ?? [] as $sections) {
                foreach ($sections as $strings) {
                    if (isset($strings[$title], $strings[$description])) $legacy[] = [$strings[$title], $strings[$description]];
                }
            }
            if ($load) {
                af_load_addon_lang($meta['id'], true);
                $current = [$lang->$title ?? $fallback[0], $lang->$description ?? $fallback[1]];
                $legacy[] = $current;
            }
        }
        return ['current'=>$current, 'legacy'=>$legacy];
    }

    private static function insert(string $table, string $id, array $task, array $labels): int
    {
        global $db;
        require_once MYBB_ROOT.'inc/functions_task.php';
        $entry = [
            'title'=>$labels[0], 'description'=>$labels[1], 'file'=>$id,
            'minute'=>$task['minute'] ?? '*', 'hour'=>$task['hour'] ?? '*', 'day'=>$task['day'] ?? '*',
            'month'=>$task['month'] ?? '*', 'weekday'=>$task['weekday'] ?? '*',
            'enabled'=>(int)$task['enabled'], 'logging'=>(int)$task['logging'], 'locked'=>0, 'lastrun'=>0,
        ];
        $entry['nextrun'] = fetch_next_run($entry);
        // MyBB's insert_query() cannot opt out of its fatal DB error page.
        // Keep the standard schema and driver, but request a recoverable result.
        $columns = '`'.implode('`,`', array_keys($entry)).'`';
        $values = implode(',', array_map([self::class, 'sqlString'], $entry));
        self::query("INSERT INTO {$table} ({$columns}) VALUES ({$values})");
        $tid = (int)$db->insert_id();
        if ($tid <= 0) throw new RuntimeException('SCHEDULER_INSERT_UNCONFIRMED');
        return $tid;
    }

    private static function sqlString(string|int $value): string
    {
        global $db;
        return "'".$db->escape_string((string)$value)."'";
    }

    private static function query(string $sql)
    {
        global $db;
        try {
            $result = $db->write_query($sql, 1);
        } catch (Throwable $error) {
            throw new RuntimeException('SCHEDULER_DATABASE_ERROR', 0, $error);
        }
        if ($result === false) throw new RuntimeException('SCHEDULER_DATABASE_ERROR');
        return $result;
    }

    private static function ensureIdle(array $row): void
    {
        if ((int)$row['locked'] > TIME_NOW - 300) throw new RuntimeException('TASK_RUNNING_RETRY');
    }

    private static function ownsFile(string $bytes, ?string $wanted, array $ownership, array $task): bool
    {
        $hash = hash('sha256', $bytes);
        return $hash === $wanted || $hash === ($ownership['hash'] ?? null)
            || in_array(hash('sha256', str_replace("\r\n", "\n", $bytes)), $task['legacy_sha256'] ?? [], true);
    }

    private static function readOptional(string $path): ?string
    {
        clearstatcache(true, $path);
        if (is_link($path)) throw new RuntimeException('TASK_FILE_CONFLICT');
        if (!file_exists($path)) return null;
        if (!is_file($path)) throw new RuntimeException('TASK_FILE_CONFLICT');
        $bytes = @file_get_contents($path);
        if ($bytes === false) throw new RuntimeException('TASK_FILE_READ_FAILED');
        return $bytes;
    }

    private static function removeFile(string $path, string $hash): void
    {
        $bytes = self::readOptional($path);
        if ($bytes === null) return;
        if (hash('sha256', $bytes) !== $hash) throw new RuntimeException('TASK_FILE_CONFLICT');
        if (!@unlink($path)) throw new RuntimeException('TASK_FILE_REMOVE_FAILED');
        if (function_exists('opcache_invalidate')) @opcache_invalidate($path, true);
    }

    private static function writeFile(string $path, string $bytes, ?string $previous, int $mode = 0644): void
    {
        $dir = dirname($path);
        if (!is_writable($dir)) throw new RuntimeException('TASK_DIRECTORY_NOT_WRITABLE');
        $temp = $dir.'/.af-task-'.bin2hex(random_bytes(12)).'.tmp';
        $handle = @fopen($temp, 'xb');
        if (!$handle) throw new RuntimeException('TASK_TEMPFILE_FAILED');
        try {
            $written = @fwrite($handle, $bytes);
            $flushed = @fflush($handle);
            fclose($handle);
            $expected = hash('sha256', $bytes);
            if (!$flushed || $written !== strlen($bytes) || @hash_file('sha256', $temp) !== $expected || !@chmod($temp, $mode)) {
                throw new RuntimeException('TASK_FILE_WRITE_FAILED');
            }
            $existing = self::readOptional($path);
            $observed = $existing === null ? null : hash('sha256', $existing);
            if ($observed !== $previous) throw new RuntimeException('TASK_FILE_CONFLICT');
            // A hard link publishes a new file atomically and fails if another writer created it.
            $published = $previous === null ? @link($temp, $path) : @rename($temp, $path);
            if (!$published) throw new RuntimeException('TASK_ATOMIC_REPLACE_FAILED');
            clearstatcache(true, $path);
            if (@hash_file('sha256', $path) !== $expected) throw new RuntimeException('TASK_FILE_VERIFY_FAILED');
            if (function_exists('opcache_invalidate')) @opcache_invalidate($path, true);
        } finally {
            if (is_file($temp) && !@unlink($temp)) error_log('[AF tasks] TASK_TEMPFILE_REMOVE_FAILED');
        }
    }
}
