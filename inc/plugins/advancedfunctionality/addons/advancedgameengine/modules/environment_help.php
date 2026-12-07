<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

require_once __DIR__.'/environment_requirements.php';

final class AF_AGE_EnvironmentHelp
{
    public static function render(array $groups, ?string $instance, string $url, array $labels, bool $installation = false): void
    {
        $issues = AF_AGE_EnvironmentRequirements::issues($groups, $installation);
        echo '<div id="age-environment-help">';
        AF_AGE_AdminUI::panel($labels, 'env_heading', 'diagnostics');
        echo '<p>'.AF_AGE_AdminUI::e(sprintf($labels['env_web'], PHP_VERSION, PHP_SAPI)).'</p>';
        $request = [];
        foreach ($issues as $name => $rows) {
            [$operation] = AF_AGE_EnvironmentRequirements::COMPONENTS[$name];
            $component = self::name($name, $labels);
            echo '<details id="age-env-'.AF_AGE_AdminUI::e($name).'"><summary>'.AF_AGE_AdminUI::e($component).' · '
                .AF_AGE_AdminUI::t($labels, 'env_op_'.$operation).'</summary><ul>';
            $affected = [];
            foreach ($rows as $row) {
                $feature = is_string($row['value']) ? $row['value'] : 'Ed25519';
                $reason = match (true) {
                    str_starts_with($row['code'], 'EXT_') => 'env_unloaded',
                    $row['detail'] === 'function_missing'
                        && !in_array($name, ['process', 'files', 'dns'], true)
                        && $rows[0]['code'] !== 'EXT_'.strtoupper($name) => 'env_loaded_no_function',
                    default => 'detail_'.$row['detail'],
                };
                $affected[] = $feature.' ('.$labels[$reason].')';
                echo '<li><code>'.AF_AGE_AdminUI::e($feature).'</code> · '.AF_AGE_AdminUI::t($labels, $reason).'</li>';
            }
            $guidance = match ($name) {
                'php' => 'env_php_select',
                'process', 'files', 'dns' => 'env_functions',
                'json', 'hash' => 'env_builtin',
                default => 'env_extension',
            };
            echo '</ul><p>'.AF_AGE_AdminUI::t($labels, $guidance).'</p></details>';
            if ($operation !== 'optional') {
                $request[] = '- '.$component.': '.implode(', ', $affected).' — '.$labels['env_op_'.$operation];
            }
        }
        if (!$issues) {
            echo '<p>'.AF_AGE_AdminUI::t($labels, 'env_no_issues').'</p>';
        }
        self::instructions($issues, self::confirmedCli($instance), $labels);
        if ($request) {
            echo '<details><summary>'.AF_AGE_AdminUI::t($labels, 'env_request').'</summary>';
            self::copy(sprintf($labels['env_request_text'], PHP_VERSION, PHP_SAPI)."\n".implode("\n", $request),
                'env_copy_request', $labels);
            echo '</details>';
        }
        echo AF_AGE_AdminUI::link($url.'&do=diagnostics#age-environment-help', $labels['env_recheck']).'</section></div>';
    }

    private static function name(string $name, array $labels): string
    {
        return match ($name) {
            'process', 'files', 'dns' => $labels['env_name_'.$name],
            'php' => 'PHP',
            'sodium' => 'Sodium',
            'openssl' => 'OpenSSL',
            'posix' => 'POSIX',
            default => $name,
        };
    }

    private static function confirmedCli(?string $instance): ?string
    {
        require_once __DIR__.'/maintenance.php';
        $summary = AF_AGE_Maintenance::summary($instance);
        $tid = $summary['tid'] ?? null;
        if (!is_int($tid)) {
            return null;
        }
        return AF_AGE_Cron::setup($instance, $tid, $summary['cron'] ?? [])['php_path'] ?? null;
    }

    private static function instructions(array $issues, ?string $cli, array $labels): void
    {
        echo '<h4>'.AF_AGE_AdminUI::t($labels, 'env_fix').'</h4><p>'.AF_AGE_AdminUI::t($labels, 'env_panel_choose').'</p>';
        foreach (['fastpanel', 'cloudlinux', 'whm', 'plesk', 'directadmin', 'ispmanager', 'other', 'shared'] as $panel) {
            echo '<details><summary>'.AF_AGE_AdminUI::t($labels, 'env_panel_'.$panel).'</summary><p>'
                .AF_AGE_AdminUI::t($labels, 'env_help_'.$panel).'</p></details>';
        }
        echo '<details><summary>'.AF_AGE_AdminUI::t($labels, 'env_panel_vps').'</summary><p>'
            .AF_AGE_AdminUI::t($labels, 'env_help_vps').'</p><p>'
            .AF_AGE_AdminUI::t($labels, $cli === null ? 'env_cli_unconfirmed' : 'env_cli_confirmed').'</p>';
        $php = $cli === null ? 'php' : self::shellArg($cli);
        $commands = ['command -v php', $php.' -v', $php.' --ini', $php.' -m'];
        foreach ($issues as $rows) {
            foreach ($rows as $row) {
                if (str_starts_with($row['code'], 'EXT_')) {
                    $commands[] = $php.' --ri '.self::shellArg($row['value']);
                } elseif (str_starts_with($row['code'], 'FN_')) {
                    $commands[] = $php.' -r '.self::shellArg('var_export(function_exists('.var_export($row['value'], true).')); echo PHP_EOL;');
                }
            }
        }
        self::copy(implode("\n", $commands), 'cron_copy_command', $labels);
        echo '</details>';
    }

    private static function shellArg(string $value): string
    {
        return "'".str_replace("'", "'\"'\"'", $value)."'";
    }

    private static function copy(string $value, string $button, array $labels): void
    {
        $safe = AF_AGE_AdminUI::e($value);
        echo '<div class="af-age-code af-age-env-copy"><pre><code>'.$safe.'</code></pre>'
            .'<button type="button" class="af-age-button" data-af-age-copy="'.$safe.'">'
            .AF_AGE_AdminUI::t($labels, $button).'</button></div>';
    }
}
