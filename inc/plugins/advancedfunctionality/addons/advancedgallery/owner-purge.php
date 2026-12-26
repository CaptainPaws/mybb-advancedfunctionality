<?php
if (!defined('IN_ADMINCP') || !IN_ADMINCP) {
    die('No direct access');
}
require_once __DIR__ . '/advancedgallery.php';

/** Bounded owner Purge. The catalogue commit is durable before physical cleanup starts. */
final class AF_AG_Owner_Purge
{
    private const OWNER = 'purge_advancedgallery_file';
    private const TABLES = ['settings', 'af_gallery_media', 'af_gallery_album_media', 'af_gallery_albums',
        'af_gallery_external_media', 'af_gallery_cleanup_jobs', 'af_gallery_audits', AF_Owner_Maintenance::ARCHIVE];

    public static function render(string $url): void
    {
        global $mybb;
        if (!AF_Owner_Maintenance::allowed('owner_purge')) {
            return;
        }
        $esc = [AF_Owner_Maintenance::class, 'esc'];
        $form = '<form method="post" action="' . $esc($url) . '"><input type="hidden" name="my_post_key" value="'
            . $esc($mybb->post_code) . '">';
        $id = $mybb->get_input('media_id', MyBB::INPUT_INT);
        $archive = $mybb->get_input('media_archive');
        $step = $mybb->get_input('media_step');
        echo '<h3>Локальный файл Gallery</h3>' . $form
            . '<label>ID медиа <input type="number" name="media_id" min="1" required></label> '
            . '<button name="media_step" value="preview">Предпросмотр</button></form>' . $form
            . '<label>ID архива партии <input name="media_archive" maxlength="64" required></label> '
            . '<button name="media_step" value="resume_preview">Ход удаления файлов</button></form>';
        try {
            if ($step === '') {
                $table = AF_Owner_Maintenance::table(AF_Owner_Maintenance::ARCHIVE);
                $recent = AF_Owner_Maintenance::rows("SELECT record_id,updated_at,
                    JSON_UNQUOTE(JSON_EXTRACT(payload,'$.plan.row.id')) AS media_id FROM {$table}
                    WHERE deleted=0 AND IF(JSON_VALID(payload),JSON_UNQUOTE(JSON_EXTRACT(payload,'$.owner')),NULL)='"
                    . self::OWNER . "' ORDER BY updated_at DESC,record_id LIMIT 25");
                if ($recent) {
                    echo '<p>Последние партии Gallery</p>' . AF_Owner_Maintenance::preview($recent);
                }
                return;
            }
            AF_Owner_Maintenance::checkPost();
            if ($step === 'apply') {
                self::checkConfirmation();
                $expected = $mybb->get_input('media_fingerprint');
                $backup = AF_Owner_Maintenance::backupAttestation($expected);
                $archive = AF_Owner_Maintenance::lifecycle('advancedgallery', static fn(): string =>
                    AF_Owner_Maintenance::transaction(self::tables(), static function () use ($id, $expected, $backup): string {
                        global $db;
                        $plan = self::plan($id, true);
                        self::checkPlan($plan, $expected);
                        $receipt = AF_Owner_Maintenance::archive(self::OWNER, $plan + ['backup_attestation' => $backup]);
                        $media = AF_Owner_Maintenance::table('af_gallery_media');
                        AF_Owner_Maintenance::query("DELETE FROM {$media} WHERE id={$id}");
                        if ($db->affected_rows() !== 1
                            || AF_Owner_Maintenance::rows("SELECT id FROM {$media} WHERE id={$id} FOR UPDATE")) {
                            throw new RuntimeException('Удаление строки каталога не подтверждено.');
                        }
                        return $receipt;
                    }));
                log_admin_action('af_gallery_owner_catalogue_purge', $id, $archive);
                echo '<p>Каталог архивирован. ID для продолжения удаления файлов ' . $esc($archive) . '.</p>';
                $step = 'resume_preview';
            }
            if ($step === 'finish') {
                self::checkConfirmation();
                $files = AF_Owner_Maintenance::lifecycle('advancedgallery', static fn(): array =>
                    AF_Owner_Maintenance::transaction(self::tables(), static function () use ($archive, $mybb): array {
                        // Hold the same catalogue and settings locks through unlink. This
                        // transaction only coordinates access; the archive is already durable.
                        $plan = self::resumePlan($archive, true);
                        self::checkPlan($plan, $mybb->get_input('media_fingerprint'));
                        $results = [];
                        foreach ($plan['remaining'] as $file) {
                            $path = $file['path'];
                            if (self::file($path, $plan['uid']) !== $file || !@unlink($path)) {
                                $results[$path] = 'FAILED';
                                break;
                            }
                            $results[$path] = 'REMOVED';
                        }
                        return $results;
                    }));
                log_admin_action('af_gallery_owner_files_purge', $archive, count($files), in_array('FAILED', $files, true));
                echo AF_Owner_Maintenance::preview($files);
                $step = 'resume_preview';
            }
            $resume = $step === 'resume_preview';
            if (!$resume && $step !== 'preview') {
                throw new RuntimeException('Неизвестная операция Gallery.');
            }
            $plan = $resume ? self::resumePlan($archive) : self::plan($id, false);
            echo AF_Owner_Maintenance::preview($plan);
            if ($plan['blocked'] || ($resume && !$plan['remaining'])) {
                return;
            }
            $fingerprint = AF_Owner_Maintenance::fingerprint($plan);
            echo $form . '<input type="hidden" name="media_fingerprint" value="' . $esc($fingerprint) . '">';
            if ($resume) {
                echo '<input type="hidden" name="media_archive" value="' . $esc($archive) . '">';
            } else {
                echo '<input type="hidden" name="media_id" value="' . $id . '">'
                    . AF_Owner_Maintenance::backupFields($fingerprint);
            }
            echo '<label><input type="checkbox" name="media_confirm" value="yes" required> '
                . 'Подтверждаю план и остановку всех отдельных писателей БД и файлов, включая очереди и ACP</label> '
                . ($resume ? '<button name="media_step" value="finish">Удалить оставшиеся файлы</button>'
                    : '<button name="media_step" value="apply">Архивировать и удалить строку каталога</button>')
                . '</form>';
        } catch (Throwable $error) {
            echo '<div class="error">' . $esc($error->getMessage()) . '</div>';
        }
    }

    private static function tables(): array
    {
        global $db;
        return array_values(array_filter(self::TABLES, static fn(string $name): bool => $db->table_exists($name)));
    }

    private static function checkConfirmation(): void
    {
        global $mybb;
        if ($mybb->get_input('media_confirm') !== 'yes') {
            throw new RuntimeException('Требуется подтверждение состава партии и остановки писателей.');
        }
    }

    private static function checkPlan(array $plan, string $expected): void
    {
        if ($plan['blocked'] || !hash_equals(AF_Owner_Maintenance::fingerprint($plan), $expected)) {
            throw new RuntimeException('План изменился или заблокирован. Повторите предпросмотр.');
        }
    }

    private static function plan(int $id, bool $lock): array
    {
        $table = AF_Owner_Maintenance::table('af_gallery_media');
        $suffix = $lock ? ' FOR UPDATE' : '';
        $row = AF_Owner_Maintenance::rows("SELECT * FROM {$table} WHERE id={$id}{$suffix}")[0] ?? [];
        if (!$row || $row['type'] !== 'local' || (int)$row['uid_owner'] < 1
            || $row['storage_path'] === '' || $row['remote_url'] !== ''
            || !isset($row['appearance_retained'], $row['cleanup_protected'], $row['usage_flags'], $row['usage_checked_at'])
            || !empty($row['appearance_retained']) || !empty($row['cleanup_protected'])
            || !empty($row['usage_flags']) || empty($row['usage_checked_at'])) {
            throw new RuntimeException('Строка не является подтверждённым неиспользуемым локальным медиа.');
        }
        $blocked = self::references($row, $suffix);
        $files = [];
        foreach (array_unique([$row['storage_path'], $row['thumb_path'], $row['preview_path']]) as $saved) {
            if ($saved === '') {
                continue;
            }
            $file = self::file($saved, (int)$row['uid_owner']);
            if (!$file) {
                $blocked[] = 'Отсутствует ожидаемый файл ' . $saved;
                continue;
            }
            if ($saved === $row['storage_path'] && $file['size'] !== (int)$row['filesize']) {
                $blocked[] = 'Размер оригинала не совпадает с медиакаталогом.';
            }
            $files[$file['path']] = $file;
        }
        return compact('row', 'files', 'blocked');
    }

    private static function resumePlan(string $archive, bool $lock = false): array
    {
        $original = AF_Owner_Maintenance::readArchive(self::OWNER, $archive, 'owner_purge')['plan'];
        $row = $original['row'];
        $id = (int)$row['id'];
        $uid = (int)$row['uid_owner'];
        $table = AF_Owner_Maintenance::table('af_gallery_media');
        $suffix = $lock ? ' FOR UPDATE' : '';
        $exists = AF_Owner_Maintenance::rows("SELECT id FROM {$table} WHERE id={$id}{$suffix}");
        $blocked = self::references($row, $suffix);
        if ($exists) {
            $blocked[] = 'Строка каталога существует. Удаление физических файлов запрещено.';
        }
        $remaining = $removed = [];
        foreach ($original['files'] as $file) {
            $current = self::file($file['path'], $uid);
            if ($current === null) {
                $removed[] = $file['path'];
            } elseif ($current === $file) {
                $remaining[] = $file;
            } else {
                $blocked[] = 'Файл изменился после архивации: ' . $file['path'];
            }
        }
        return compact('archive', 'id', 'uid', 'remaining', 'removed', 'blocked');
    }

    private static function references(array $row, string $suffix): array
    {
        global $db;
        $id = (int)$row['id'];
        $uid = (int)$row['uid_owner'];
        $settings = AF_Owner_Maintenance::table('settings');
        $states = array_column(AF_Owner_Maintenance::rows("SELECT name,value FROM {$settings} WHERE name IN
            ('boardclosed','af_advancedgallery_enabled','af_advancedappearance_enabled','af_advancedprofileui_enabled',
             'af_advancedprofilefields_enabled','af_advancededitor_enabled','af_advancedcharacters_enabled',
             'af_advancedsignaturebuilder_enabled') ORDER BY name{$suffix}"), 'value', 'name');
        $blocked = [];
        if (($states['boardclosed'] ?? '') !== '1') {
            $blocked[] = 'Требуется закрытый для записи форум.';
        }
        unset($states['boardclosed']);
        foreach ($states as $name => $value) {
            if ((string)$value !== '0') {
                $blocked[] = 'Активен владелец или потребитель: ' . $name;
            }
        }
        $media = AF_Owner_Maintenance::table('af_gallery_media');
        $where = [];
        foreach (array_unique([$row['storage_path'], $row['thumb_path'], $row['preview_path']]) as $saved) {
            if ($saved !== '') {
                $needle = $db->escape_string_like(basename($saved));
                foreach (['storage_path', 'thumb_path', 'preview_path', 'remote_url'] as $column) {
                    $where[] = "{$column} LIKE '%{$needle}%'";
                }
            }
        }
        if (AF_Owner_Maintenance::rows("SELECT id FROM {$media} WHERE id<>{$id} AND ("
            . implode(' OR ', $where) . ") LIMIT 1{$suffix}")) {
            $blocked[] = 'Путь используется другим медиа.';
        }
        foreach (['af_gallery_album_media' => "media_id={$id}", 'af_gallery_albums' => "cover_media_id={$id}",
            'af_gallery_external_media' => "media_id={$id}",
            'af_gallery_cleanup_jobs' => "uid_owner={$uid} AND expires_at>=" . TIME_NOW] as $name => $condition) {
            if ($db->table_exists($name)) {
                $table = AF_Owner_Maintenance::table($name);
                if (AF_Owner_Maintenance::rows("SELECT 1 FROM {$table} WHERE {$condition} LIMIT 1{$suffix}")) {
                    $blocked[] = 'Есть связь или активная очистка: ' . $name;
                }
            }
        }
        if (AF_Owner_Maintenance::hasForeignKeysTo('af_gallery_media')) {
            $blocked[] = 'Каталог используется внешним ключом.';
        }
        $probe = ag_cleanup_probe($uid, [$row], true);
        if ($probe['unknown']) {
            $blocked[] = 'Проверка ссылок Gallery неполная.';
        }
        foreach ($probe['candidate_tables'] as $source) {
            $blocked[] = 'Возможна сохранённая ссылка: ' . $source;
        }
        return $blocked;
    }

    private static function file(string $saved, int $uid): ?array
    {
        clearstatcache(true);
        $path = ag_cleanup_local_path($saved, $uid);
        $root = rtrim(af_ag_resolve_upload_path(), '/') . '/af_gallery/' . $uid;
        $relative = substr($path, strlen($root) + 1);
        if (realpath($root) !== $root || realpath(dirname($path)) !== dirname($path)
            || !preg_match('~\A[0-9]{4}/(?:0[1-9]|1[0-2])/[a-f0-9]{32}(?:_thumb)?\.(?:jpg|jpeg|png|gif|webp)\z~D', $relative)) {
            throw new RuntimeException('Не доказан путь штатной загрузки Gallery.');
        }
        if (!file_exists($path)) {
            return null;
        }
        $stat = lstat($path);
        $hash = hash_file('sha256', $path);
        if (!$stat || $stat['nlink'] !== 1 || realpath($path) !== $path || !is_string($hash)) {
            throw new RuntimeException('Не подтверждены уникальность и содержимое локального файла.');
        }
        return ['path' => $path, 'sha256' => $hash, 'size' => $stat['size'], 'device' => $stat['dev'],
            'inode' => $stat['ino'], 'mtime' => $stat['mtime'], 'ctime' => $stat['ctime']];
    }
}
