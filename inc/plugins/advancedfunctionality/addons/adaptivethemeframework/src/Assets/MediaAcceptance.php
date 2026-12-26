<?php
declare(strict_types=1);

namespace ATF\Assets;

use DomainException;

if (!defined('IN_MYBB')) { die('No direct access'); }

final class MediaAcceptance
{
    public const SETTING = 'af_atf_studio_auto_accept_media';

    public static function intent(object $db, string $mime): array
    {
        global $mybb;
        if (!self::enabled($db)
            || !\ATF\Application\StudioV1::allowed('security')) return [];

        require_once __DIR__.'/Catalog.php';
        $resource = $mybb->get_input('resource', \MyBB::INPUT_INT);
        $svg = $mime === 'image/svg+xml';
        $catalog = new Catalog($db);
        $row = $resource > 0 ? $catalog->resource($resource) : null;
        if ($resource > 0 && (!$row || $row['origin'] !== 'custom' || $row['state'] !== 'draft')) return [];
        $type = $row['type'] ?? $mybb->get_input('resource_new');
        if ($type === '') $type = $svg ? 'svg' : 'image';
        if (!in_array($type, Catalog::MEDIA_TYPES, true)
            || ($svg && in_array($type, ['background','image','texture'], true))
            || (!$svg && $type === 'svg')) return [];
        return ['type'=>$type, 'resource'=>$resource, 'version'=>(int)($row['revision_no'] ?? 0)];
    }

    private static function enabled(object $db): bool
    {
        $table = TABLE_PREFIX.'settings';
        $key = self::SETTING;
        $setting = $db->write_query("SELECT value FROM {$table} WHERE name='{$key}'", true);
        return $setting && (string)$db->fetch_field($setting, 'value') === '1';
    }

    private static function permitted(object $db, int $actor): bool
    {
        global $mybb;
        if ($actor < 1 || (defined('ATF_STUDIO_FLAGS') && (!is_array(ATF_STUDIO_FLAGS)
            || (ATF_STUDIO_FLAGS['studio_enabled'] ?? true) !== true))) return false;
        if (!self::enabled($db)) return false;
        $prefix = TABLE_PREFIX;
        $query = $db->write_query("SELECT uid,usergroup,additionalgroups FROM {$prefix}users WHERE uid={$actor}", true);
        $user = $query ? $db->fetch_array($query) : null;
        if (!$user || empty(usergroup_permissions($user['usergroup'].($user['additionalgroups'] ? ','.$user['additionalgroups'] : ''))['cancp'])) return false;

        $admin = MYBB_ROOT.($mybb->config['admin_dir'] ?? 'admin').'/';
        $metadata = $admin.'modules/advancedfunctionality/module_meta.php';
        if (!is_file($metadata) || !is_file($admin.'inc/functions.php')) return false;
        require_once $metadata;
        require_once $admin.'inc/functions.php';
        $registered = advancedfunctionality_admin_permissions()['permissions'] ?? [];
        $actions = ['index','atf_studio_view','atf_studio_assets','atf_studio_security'];
        $current = $mybb->user;
        try {
            // MyBB resolves additional groups from the current user even with an explicit UID.
            $mybb->user = $user;
            $permissions = is_super_admin($actor) ? array_fill_keys($actions, 1)
                : (get_admin_permissions($actor)['advancedfunctionality'] ?? []);
        } finally {
            $mybb->user = $current;
        }
        foreach ($actions as $action) {
            if (empty($registered[$action]) || empty($permissions[$action])) return false;
        }
        return true;
    }

    public static function apply(object $db, int $id, int $actor, array $facts): void
    {
        $intent = $facts['acceptance'] ?? null;
        if (!$intent) return;
        unset($facts['acceptance']);
        $table = TABLE_PREFIX.'af_atf_media';
        try {
            if (!self::permitted($db, $actor)) throw new DomainException('atf.media_denied');
            require_once __DIR__.'/Catalog.php';
            $catalog = new Catalog($db);
            $resource = $intent['resource'];
            $row = $resource ? $catalog->resource($resource) : null;
            if ($resource && (!$row || $row['type'] !== $intent['type']
                || (int)$row['revision_no'] !== $intent['version'])) throw new DomainException('atf.resource_conflict');
            $slug = 'upload-'.$id.'-'.substr($facts['source'], 0, 12);
            $passport = $row ? json_decode($row['passport_json'] ?: '{}', true, 64, JSON_THROW_ON_ERROR) : [];
            $passport += ['schemaVersion'=>1, 'name'=>$row['slug'] ?? $slug, 'license'=>'unspecified',
                'author'=>'unspecified', 'source'=>'ACP', 'description'=>'', 'tags'=>[], 'dependencies'=>[]];
            $bind = static function (int $resourceId, int $revisionId) use ($db, $table, $facts, $id, $actor): void {
                if (!self::permitted($db, $actor)) throw new DomainException('atf.media_denied');
                $record = $db->escape_string(json_encode($facts + ['admitted'=>[
                    'resourceId'=>$resourceId, 'revisionId'=>$revisionId,
                ]], JSON_THROW_ON_ERROR));
                if (!$db->write_query("UPDATE {$table} SET state='accepted',derivative='{$record}'
                    WHERE id={$id} AND actor={$actor} AND state='review'", true) || $db->affected_rows() !== 1) {
                    throw new DomainException('atf.media_conflict');
                }
            };
            if ($resource) {
                $catalog->admitMedia($resource, $intent['version'], $id, $actor, $passport, $bind, true);
            } else {
                require_once dirname(__DIR__).'/Packages/PortableGraph.php';
                $catalog->createWithRevision(\ATF\Packages\PortableGraph::uuid(), $slug, $intent['type'],
                    $passport, [$id,$actor,true], $bind);
            }
        } catch (DomainException $error) {
            // Leave a verified derivative available for explicit review if authorization or the target changed.
            $facts['acceptanceFailure'] = $error->getMessage();
            $record = $db->escape_string(json_encode($facts, JSON_THROW_ON_ERROR));
            if (!$db->write_query("UPDATE {$table} SET derivative='{$record}'
                WHERE id={$id} AND actor={$actor} AND state='review'", true)) {
                throw new \RuntimeException('atf.media_record');
            }
        }
    }
}
