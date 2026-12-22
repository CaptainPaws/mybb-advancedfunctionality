<?php
if (!defined('IN_MYBB') || !defined('IN_ADMINCP')) die('No direct access');

final class AF_ATF_Admin_Library_Storage
{
    public static function readError(array $state): string
    {
        if ($state['migration'] !== 'ready') return 'Миграция библиотек ATF не завершена. Откройте диагностику ATF.';
        if ($state['issues'] || $state['policy']['source'] !== 'current') {
            return 'Хранилище содержит недоступные или повреждённые записи. Сохранение заблокировано. Откройте диагностику ATF.';
        }
        return '';
    }

    public static function write(string $kind, array $state, array $library, AF_ATF_Admin_Save_Trace $trace,
        ?callable $afterSave = null): string
    {
        try {
            $revision = $afterSave === null ? af_atf_config_save($kind, $state, $library)
                : af_atf_config_store('config')->transaction(static function () use ($kind, $state, $library, $afterSave): string {
                    $revision = af_atf_config_save($kind, $state, $library, true);
                    $afterSave();
                    return $revision;
                });
            $trace->add('Хранилище', ['запись и контрольное чтение'=>'OK', 'ревизия'=>$revision, 'кеш'=>'в пределах запроса']);
            return '';
        } catch (RuntimeException $error) {
            $trace->add('Хранилище', 'Ошибка записи или конфликт ревизий');
            return $error->getMessage();
        } catch (Throwable) {
            $trace->add('Хранилище', 'Ошибка валидации или записи');
            return 'Сохранение в хранилище ATF не подтверждено.';
        }
    }

}

final class AF_ATF_Admin_Save_Trace
{
    private array $report = [];

    public function __construct(string $type, bool $new)
    {
        global $mybb;
        if ($mybb->request_method === 'post' && $mybb->get_input('atf_trace') === '1') {
            $this->report = [
                'Операция'=>bin2hex(random_bytes(8)), 'Тип'=>$type, 'Режим'=>$new ? 'Создание' : 'Редактирование',
                'Время UTC'=>gmdate('c'), 'Версия ATF'=>AF_ADAPTIVETHEMEFRAMEWORK_VERSION, 'Этапы'=>[],
            ];
        }
    }

    public function add(string $stage, mixed $result): void
    {
        if ($this->report) $this->report['Этапы'][$stage] = $result;
    }

    public function output(string $status): bool
    {
        if (!$this->report) return false;
        $this->report['Итог'] = $status;
        echo '<details class="af-acp-panel" data-atf-save-report open><summary>Отчёт операции сохранения</summary><pre>'
            .af_atf_header_escape(json_encode($this->report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))
            .'</pre><button type="button" data-atf-copy-report>Копировать отчёт</button></details>';
        return true;
    }

    public static function control(): string
    {
        global $mybb;
        return '<label><input type="checkbox" name="atf_trace" value="1"'
            .($mybb->get_input('atf_trace') === '1' ? ' checked' : '').'> Диагностика этой операции</label>';
    }
}
