<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP') || !IN_ADMINCP) die('No direct access');

require_once AF_ADMIN.'owner-maintenance.php';
require_once __DIR__.'/adaptivethemeframework.php';

final class AF_ATF_Admin_Template_Storage
{
    public static function render(): void
    {
        global $lang;
        if (!AF_Owner_Maintenance::allowed()) {
            echo '<p role="alert">'.htmlspecialchars_uni($lang->access_denied).'</p>';
            return;
        }

        echo '<h2>ATF template storage / Хранилище шаблонов ATF</h2>';
        try {
            $engines = af_atf_template_storage_engines(af_atf_template_storage_tables());
        } catch (Throwable $error) {
            echo '<p role="alert">'.htmlspecialchars_uni($error->getMessage()).'</p>';
            return;
        }

        $table = new Table;
        $table->construct_header('Таблица / Table');
        $table->construct_header('Движок / Engine');
        foreach ($engines as $name => $engine) {
            $table->construct_cell(htmlspecialchars_uni($name));
            $table->construct_cell(htmlspecialchars_uni($engine ?? 'Не определён / Unknown'));
            $table->construct_row();
        }
        $table->output('Проверка текущей БД MyBB');
        echo '<p>'.htmlspecialchars_uni(af_atf_storage_backup_notice()).'</p>';
        echo '<p><a href="index.php?module=advancedfunctionality">'.htmlspecialchars_uni($lang->af_admin_title).'</a></p>';
    }
}
