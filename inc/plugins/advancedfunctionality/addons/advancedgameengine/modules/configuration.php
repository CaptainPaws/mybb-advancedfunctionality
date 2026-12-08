<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_Configuration
{
    private const GROUP = 'af_advancedgameengine';
    private const INSTANCE = 'af_advancedgameengine_instance_id';
    private const MODE = 'af_advancedgameengine_mode';

    public const DISABLED = 'DISABLED';
    public const PORTABLE = 'PORTABLE';
    public const SERVICE = 'SERVICE';

    public static function install(): void
    {
        global $db, $lang;

        if (!defined('IN_ADMINCP') || !IN_ADMINCP) {
            throw new RuntimeException('ACP_REQUIRED');
        }

        // Both settings are managed by AGE. MyBB renders no editable input for this optionscode.
        $settings = $db->simple_select('settings', 'name', "name IN ('".self::INSTANCE."','".self::MODE."')");
        $present = [];
        while ($setting = $db->fetch_array($settings)) {
            $present[$setting['name']] = true;
        }
        if (!isset($present[self::INSTANCE])) {
            $id = bin2hex(random_bytes(16));
            $gid = af_ensure_settinggroup(self::GROUP, $lang->af_advancedgameengine_group ?? self::GROUP,
                $lang->af_advancedgameengine_group_desc ?? '');
            // Insert-only: even a coincident enable must never overwrite an existing ID.
            $db->insert_query('settings', [
                'gid' => $gid,
                'name' => self::INSTANCE,
                'title' => $db->escape_string($lang->af_advancedgameengine_setting_instance_title ?? self::INSTANCE),
                'description' => $db->escape_string($lang->af_advancedgameengine_setting_managed_desc ?? ''),
                'optionscode' => 'af_internal',
                'value' => $id,
                'disporder' => 2,
            ]);
        }

        if (!isset($present[self::MODE])) {
            af_ensure_setting(self::GROUP, self::MODE, $lang->af_advancedgameengine_setting_mode_title ?? self::MODE,
                $lang->af_advancedgameengine_setting_managed_desc ?? '', 'af_internal', self::DISABLED, 3);
        }
    }

    public static function instanceId(): ?string
    {
        global $db;

        // A divergent clone or an ambiguous settings entry must never trigger automatic rotation.
        $query = $db->simple_select('settings', 'value', "name='".self::INSTANCE."'", ['limit' => 2]);
        if ($db->num_rows($query) !== 1) {
            return null;
        }
        $id = $db->fetch_field($query, 'value');
        return is_string($id) && preg_match('/\A[0-9a-f]{32}\z/', $id) === 1 ? $id : null;
    }

    public static function requestedMode(): string
    {
        global $db;

        $query = $db->simple_select('settings', 'value', "name='".self::MODE."'", ['limit' => 2]);
        $stored = $db->num_rows($query) === 1 ? $db->fetch_field($query, 'value') : null;
        return in_array($stored, [self::DISABLED, self::PORTABLE, self::SERVICE], true) ? $stored : 'UNKNOWN';
    }

    // Called by authorized lifecycle actions while holding the Guard lock.
    public static function saveMode(string $mode): void
    {
        global $db;

        if (!in_array($mode, [self::DISABLED, self::PORTABLE], true) || self::requestedMode() === 'UNKNOWN') {
            throw new RuntimeException('MANAGEMENT_MODE_UNAVAILABLE');
        }
        $db->update_query('settings', ['value' => $mode], "name='".self::MODE."'");
        if (self::requestedMode() !== $mode) {
            throw new RuntimeException('MANAGEMENT_MODE_UNAVAILABLE');
        }
        if (function_exists('rebuild_settings')) {
            rebuild_settings();
        }
    }

    public static function mode(): array
    {
        $selected = self::requestedMode();
        $effective = self::DISABLED;
        if ($selected === self::PORTABLE && defined('IN_ADMINCP') && IN_ADMINCP) {
            require_once __DIR__.'/portable_transport.php';
            if (AF_AGE_PortableTransport::readiness()['status'] === 'READY') {
                $effective = self::PORTABLE;
            }
        }
        return compact('selected', 'effective');
    }
}
