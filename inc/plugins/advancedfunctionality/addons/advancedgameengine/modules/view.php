<?php

if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) {
    exit;
}

final class AF_AGE_View
{
    private static function escape(string $value): string
    {
        return htmlspecialchars_uni($value);
    }

    private static function label(array $labels, string $key): string
    {
        return self::escape($labels[$key] ?? $key);
    }

    public static function notice(string $message): void
    {
        echo '<p class="error" role="alert">'.self::escape($message).'</p>';
    }

    public static function navigation(string $base, string $active, array $labels): void
    {
        global $page;

        $tabs = [];
        foreach (['overview', 'diagnostics', 'security', 'installation'] as $tab) {
            if (in_array($tab, ['diagnostics', 'security'], true) && !AF_AGE_Acl::allows('engine.diagnostics')) {
                continue;
            }
            $tabs[$tab] = [
                'title' => self::label($labels, $tab),
                'link' => self::escape($base.($tab === 'overview' ? '' : '&do='.$tab)),
            ];
        }
        $page->output_nav_tabs($tabs, $active);
    }

    public static function overview(string $version, array $state, array $checks, array $labels): void
    {
        $summary = [
            'age_version' => self::escape($version),
            'instance_id' => $state['instance_id'] === null ? self::label($labels, 'UNKNOWN') : '<code>'.self::escape($state['instance_id']).'</code>',
            'af_status' => self::label($labels, $state['af']),
            'age_status' => self::label($labels, $state['age']),
            'selected_mode' => self::label($labels, $state['mode']['selected']),
            'effective_mode' => self::label($labels, $state['mode']['effective']),
            'rust_status' => self::label($labels, $state['rust']),
            'environment_status' => self::label($labels, $state['environment']),
            'runtime_status' => self::label($labels, $state['runtime']),
            'game_operations' => self::label($labels, $state['operations']),
        ];
        foreach ($state['modes'] as $mode => $availability) {
            $summary['mode_'.$mode] = self::label($labels, $availability);
        }
        self::summary($labels, 'overview', $summary);
        echo '<p>'.self::label($labels, 'guard_overview_note').'</p>';
        if ($state['rust'] === 'NOT_INSTALLED') {
            echo '<p>'.self::label($labels, 'protection_runtime_absent').'</p>';
        }
        echo '<p>'.self::label($labels, 'protection_future_modes').'</p>';
        if ($state['instance_id'] === null) {
            self::notice($labels['recommend_check_identity']);
        }
        if ($state['mode']['selected'] !== $state['mode']['effective']) {
            self::notice($labels['mode_unavailable']);
        }
        if ($checks['runtime_root']['kind'] === 'UNSAFE') {
            self::notice($labels['detail_path_unsafe'].' '.$labels['recommend_check_paths']);
        }
    }

    public static function installation(array $state, array $labels): void
    {
        self::summary($labels, 'installation', [
            'rust_status' => self::label($labels, $state['rust']),
            'HTTP_GUARD' => self::label($labels, 'guard_'.($state['guard'] ?? 'NOT_VERIFIED')),
            'ENGINE_ADMISSION' => self::label($labels, ($state['guard'] ?? null) === 'VERIFIED' ? 'PASS' : 'BLOCKED'),
        ]);
        echo '<p>'.self::label($labels, 'installation_pending').'</p>';
    }

    private static function summary(array $labels, string $heading, array $items): void
    {
        $table = new Table;
        $table->construct_header(self::label($labels, 'check'));
        $table->construct_header(self::label($labels, 'value'));
        foreach ($items as $key => $value) {
            $table->construct_cell(self::label($labels, $key));
            $table->construct_cell($value);
            $table->construct_row();
        }
        $table->output(self::label($labels, $heading));
    }

    public static function diagnostics(array $groups, array $labels): void
    {
        echo '<p>'.self::label($labels, 'diagnostics_intro').'</p>';
        foreach ($groups as $group => $rows) {
            $blocked = in_array('BLOCKED', array_column($rows, 'status'), true);
            echo '<details'.($blocked || $group === 'platform' ? ' open' : '').'><summary>'
                .self::label($labels, 'group_'.$group).($blocked ? ' · '.self::label($labels, 'BLOCKED') : '')
                .'</summary>';
            $table = new Table;
            foreach (['check', 'value', 'status', 'explanation'] as $column) {
                $table->construct_header(self::label($labels, $column));
            }
            foreach ($rows as $row) {
                $code = $row['code'];
                $name = str_starts_with($code, 'FN_') ? 'function_check' : (str_starts_with($code, 'EXT_') ? 'extension_check' : $code);
                $table->construct_cell(self::label($labels, $name).'<br><code>'.self::escape($code).'</code>');
                $value = $row['value'];
                $table->construct_cell(match (true) {
                    $value === null => self::label($labels, 'empty_value'),
                    is_bool($value) => self::label($labels, $value ? 'yes' : 'no'),
                    default => self::escape((string)$value),
                });
                $status = self::label($labels, $row['status']);
                $table->construct_cell($row['status'] === 'BLOCKED' ? '<strong>'.$status.'</strong>' : $status);
                $detail = self::label($labels, 'detail_'.$row['detail']);
                if ($row['recommendation'] !== null) {
                    $detail .= '<br><strong>'.self::label($labels, 'recommend_'.$row['recommendation']).'</strong>';
                }
                $table->construct_cell($detail);
                $table->construct_row();
            }
            $table->output(self::label($labels, 'group_'.$group));
            echo '</details><br>';
        }
    }
}
