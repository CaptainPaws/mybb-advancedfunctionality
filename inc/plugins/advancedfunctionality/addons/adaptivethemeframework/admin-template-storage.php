<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) die('No direct access');

require_once AF_ADMIN.'owner-maintenance.php';
require_once __DIR__.'/adaptivethemeframework.php';

final class AF_ATF_Admin_Template_Storage
{
    private const URL = 'index.php?module=advancedfunctionality&af_view=atf_template_storage';

    private static function plan(): array
    {
        global $db;
        $engines = af_atf_template_storage_engines(af_atf_template_storage_tables());
        $database = (string)(AF_Owner_Maintenance::rows('SELECT DATABASE() AS name')[0]['name'] ?? '');
        $convert = [];
        $blocked = [];
        foreach ($engines as $table => $engine) {
            if ($engine === 'InnoDB') continue;
            if ($engine === 'MyISAM') {
                $convert[] = $table;
            } elseif ($engine !== null || $table !== TABLE_PREFIX.AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME
                || $db->table_exists(AF_ADAPTIVETHEMEFRAMEWORK_TEMPLATE_TABLE_NAME)) {
                $blocked[] = $table;
            }
        }
        $available = false;
        foreach (AF_Owner_Maintenance::rows('SHOW ENGINES') as $row) {
            if (($row['Engine'] ?? '') === 'InnoDB' && in_array($row['Support'], ['YES','DEFAULT'], true)) $available = true;
        }
        return compact('database', 'engines', 'convert', 'blocked', 'available');
    }

    public static function render(): void
    {
        global $mybb, $lang;
        if (!AF_Owner_Maintenance::allowed()) {
            echo '<p role="alert">'.htmlspecialchars_uni($lang->access_denied).'</p>';
            return;
        }

        echo '<h2>ATF template storage / Хранилище шаблонов ATF</h2>';
        try {
            if ($mybb->request_method === 'post') {
                AF_Owner_Maintenance::checkPost();
                AF_Owner_Maintenance::lifecycle(AF_ADAPTIVETHEMEFRAMEWORK_ID, static function () use ($mybb): void {
                    $plan = self::plan();
                    $fingerprint = AF_Owner_Maintenance::fingerprint($plan);
                    AF_Owner_Maintenance::backupAttestation($fingerprint);
                    if (!$plan['database'] || !$plan['available'] || $plan['blocked'] || !$plan['convert']
                        || $mybb->get_input('confirm_conversion') !== 'yes') {
                        throw new RuntimeException('Конвертация не подтверждена или условия изменились. Проверьте текущий план.');
                    }
                    foreach ($plan['convert'] as $table) {
                        try {
                            AF_Owner_Maintenance::query("ALTER TABLE `{$table}` ENGINE=InnoDB");
                            af_atf_require_template_storage([$table]);
                        } catch (Throwable) {
                            throw new RuntimeException("Конвертация {$table} не подтверждена. Проверьте ALTER/CREATE/INSERT, свободное место и текущий план. Предыдущие конвертации MySQL уже применены.");
                        }
                    }
                    log_admin_action('atf_template_storage', $fingerprint);
                });
                echo '<p role="status">Движки подготовлены. Повторите исходное действие ATF в списке аддонов.</p>';
            }
        } catch (Throwable $error) {
            echo '<p role="alert">'.htmlspecialchars_uni($error->getMessage()).'</p>';
        }

        try {
            $plan = self::plan();
        } catch (Throwable $error) {
            echo '<p role="alert">'.htmlspecialchars_uni($error->getMessage()).'</p>';
            return;
        }
        $table = new Table;
        $table->construct_header('Таблица / Table');
        $table->construct_header('Движок / Engine');
        foreach ($plan['engines'] as $name => $engine) {
            $table->construct_cell(htmlspecialchars_uni($name));
            $table->construct_cell(htmlspecialchars_uni($engine ?? 'Не определён / Unknown'));
            $table->construct_row();
        }
        $table->output('Проверка текущей БД MyBB');

        if (!$plan['database'] || !$plan['available'] || $plan['blocked']) {
            echo '<p role="alert">Проверьте доступ к перечисленным таблицам и поддержку InnoDB на сервере MySQL. Для неизвестного или другого движка обратитесь к администратору БД.</p>';
            return;
        }
        if (!$plan['convert']) {
            echo '<p>Эта проверка не выявила таблиц, которые нужно конвертировать. При установке новая таблица владения создаётся в InnoDB.</p>';
            return;
        }
        echo '<p>Выделите окно обслуживания и приостановите запись шаблонов. Сделайте резервную копию БД и проверьте восстановление трёх перечисленных таблиц. Проверьте свободное место и права MySQL на ALTER, CREATE и INSERT.</p>'
            .'<p>MySQL перестраивает только перечисленные таблицы MyISAM. Каждая конвертация применяется отдельно. При сбое откройте текущий план и заново подтвердите копию для оставшихся таблиц.</p>'
            .'<form method="post" action="'.htmlspecialchars_uni(self::URL).'"><input type="hidden" name="my_post_key" value="'.htmlspecialchars_uni($mybb->post_code).'">'
            .AF_Owner_Maintenance::backupFields(AF_Owner_Maintenance::fingerprint($plan))
            .'<label><input type="checkbox" name="confirm_conversion" value="yes" required> Подтверждаю конвертацию показанных таблиц MyISAM в InnoDB</label>'
            .'<p><button type="submit">Конвертировать таблицы</button></p></form>';
    }
}
