# ATF Theme Studio 1.0

**Design Baseline 1.0 / Revision 6 — 192/192 решений, 14/14 блоков APPROVED.** Это согласование проекта, а не статус реализации или ручной приёмки на WARP. Технические документы подготовлены 18.12.2026 на основе [согласования](https://docs.google.com/document/d/1wQFaYTpADoxFYJ9J9D0U1M_6AEOkiJ1Tfb0kiHk9QMI/edit) и среза [main 4a53095e](https://github.com/CaptainPaws/mybb-advancedfunctionality/commit/4a53095e541559bc9243d7dd87fe259fc5c7ee64). Папка `docs/ATFThemeStudio` выбрана по прямому указанию владельца; проектная документация не меняет рабочий код или общий roadmap.

## Навигация

| Документ | Назначение | Приоритет |
|---|---|---|
| [ATF_THEME_STUDIO_MASTER_SPEC.md](ATF_THEME_STUDIO_MASTER_SPEC.md) | Все решения TS-A01–A192 с утверждёнными формулировками, подробными исходными описаниями, таблицами и примерами | P0 |
| [ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md) | Слои, ERD и логическая схема, API, compiler, build, runtime, storage, ADR gates | P0 |
| [ATF_COMPONENT_CONTRACTS.md](ATF_COMPONENT_CONTRACTS.md) | Токены, материалы, компоненты, слоты, состояния, геометрия, визуальные шаблоны и integration | P0 |
| [ATF_ASSET_PACKAGE_SPECIFICATION.md](ATF_ASSET_PACKAGE_SPECIFICATION.md) | Library, совместимость, ревизии, зависимости, .atftheme и Studio Backup | P1 |
| [ATF_SECURITY_ARCHITECTURE.md](ATF_SECURITY_ARCHITECTURE.md) | ACP roles, upload/SVG/CSS/JS, threat model, isolation, recovery | P0 |
| [ATF_STUDIO_UI_SPECIFICATION.md](ATF_STUDIO_UI_SPECIFICATION.md) | Easy, Advanced, Expert; редакторы, preview, пользовательская панель, diagnostics | P1 |
| [ATF_MIGRATION_PLAN.md](ATF_MIGRATION_PLAN.md) | Strangler Fig, источники и владельцы, dry run, snapshots, адаптеры, ручная приёмка | P0 |
| [ATF_IMPLEMENTATION_ROADMAP.md](ATF_IMPLEMENTATION_ROADMAP.md) | 13 этапов, 35 задач, 192 связи TS-A → contract → task → acceptance, 18 gates release | P0 |
| [audits/MAIN_BASELINE_AUDIT.md](audits/MAIN_BASELINE_AUDIT.md) | Статический срез целевого ATF и интеграций, факты текущего main, риски и ограничения | Evidence |

## Правила использования

1. Согласованные TS-A — источник истины; позднейшие решения уточняют предыдущие. Master сохраняет первичное содержимое согласования (текстовая версия, таблицы, примеры; иллюстрации/интерактивные виджеты остаются в Google Docs). Представленные концепты не утверждённые пиксельные макеты.
2. Специализированные документы — рабочая техническая конкретизация; новые физические названия/схемы, API, лимиты и deployment-пути являются кандидатами до закрытия ADR, не подтверждённой реализацией. Не менять решения без согласования с владельцем; при противоречии оформить ADR.
3. Прочитать [AGENTS.md](../../AGENTS.md), затем конкретный TS-A и профильный контракт по матрице дорожной карты; не каждый раз весь комплект. Действующие [контракты ATF](../contracts/ATF_VISUAL_FAMILY_CONTRACT.md) и AF [Config Store](../contracts/AF_STRUCTURED_CONFIGURATION.md), [Asset Delivery](../contracts/FRONTEND_ASSET_MANIFEST_CONTRACT.md) остаются в силе до явно утверждённого переноса.
4. Не создавать новый addon/параллельный renderer, не изменять MyBB core. Никаких автотестов. Проверки целостности в пределах AGENTS.md; ручная визуальная/функциональная приёмка владельцем. Не трогать production данные без отдельной задачи/разрешения.
5. После каждой реализации: отчёт с исходными TS-A, затронутыми файлами, действительным состоянием, ограничениями и ручной приёмкой; не объявлять production READY до фактического принятия. Перед работой сверить свежую main и активные задачи ATF-VF.

## Необходимые следующие решения

Закрыть открытые D-01–D-09 ([Technical Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md#8-adr-gates-open-not-approvals)) в рамках ATF-TS-00/01 по мере соответствующих задач: точные схемы/DDL, reuse preferences/config, имена API, выбор parser/sanitizer, отдельный preview origin и actual worker/storage capability, перенос AFN visual fields, resource budgets. Никаких этих изменений в данном коммите не производится. Необходима художественная матрица совместимости шести системных семейств, отдельная от инженерной проверенной совместимости.

Документация — подготовленный baseline для дальнейшей работы; код, production runtime, миграции, визуальное соответствие и выполнение критериев 1.0 не проверялись.

## ATF-TS-RECOVERY · проверка установленного ATF 0.49.17

### Сначала без записи

Сравнить с целевым коммитом файлы `inc/plugins/advancedfunctionality.php`, `inc/plugins/advancedfunctionality/tasks.php` и внутри `addons/adaptivethemeframework/` файлы `manifest.php`, `adaptivethemeframework.php`, `admin.php`, каталоги `src/`, `tasks/` и `assets/`. При наличии Git использовать `git diff --exit-code <commit> -- <пути>`, иначе сверить SHA-256 с чистой выгрузкой. Версия в манифесте и bootstrap должна совпасть. Генерируемый AF файл `<ACP>/modules/advancedfunctionality/module_meta.php` должен содержать `af_studio_acp_permissions_v2` и `atf_studio_view`. Проверить право записи AF в каталог модуля при обновлении старого файла. Исходная main 42065223 имела версию 0.49.16 и требовала явного studio_enabled=true.

- Нет вкладки у всех. Проверить включение AF и ATF, актуальность модуля прав, явное отключение studio_enabled в ATF_STUDIO_FLAGS. В 0.49.17 без явного запрета доступны Studio, custom_families и preview. Операции требуют собственных прав.
- Нет вкладки только у части администраторов. Проверить штатные разрешения MyBB для AdvancedFunctionality, в том числе index и ATF Studio · View. Для сценария нужны Create families, Edit drafts, Preview components. Для обслуживания нужен Manage security. Права не выдаются автоматически.
- Вкладка есть, схема недоступна. Проверить ATF_STUDIO_SCHEMA_ENABLED и список отсутствующих таблиц. Подставить реальный префикс вместо mybb_ в запросах ниже. Проверить InnoDB, JSON, поддержку рекурсивных CTE для каталога и права на создание недостающих таблиц.

```sql
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND LEFT(TABLE_NAME,12)='mybb_af_atf_';
SELECT tid,file,enabled,lastrun,nextrun,locked FROM mybb_tasks WHERE file='af_atf_operations';
```

### Обновление и закрытая сборка владельцем

1. Обновить комплект файлов. Для уже работающего ATF открыть ACP → AdvancedFunctionality → Adaptive Theme Framework → Theme Studio. Если AF только обновил старый module_meta.php, открыть раздел повторно. Нажать «Обновить схему Studio и задачу MyBB» с Manage security. Этот POST с CSRF использует штатный AF_Task_Manager и добавляет недостающие таблицы, включая af_atf_worker_health. Существующие таблицы не пересоздаются. При несовместимой старой структуре остановить запись и сопоставить её со StudioSchema и CatalogSchema. Шаблоны форума, Legacy и публичные указатели этот POST не меняет.
2. Убедиться, что есть одна строка af_atf_operations. Новая строка включена. Для прежней строки с enabled=0 использовать «Диспетчер задач MyBB» → ATF Theme Studio → включить, штатное расписание каждую минуту. Проверить совпадение SHA-256 исходника задачи и inc/tasks/af_atf_operations.php. При конфликте файла проверить происхождение и квитанцию AF до повторной синхронизации.
3. Для D-05 в общей доверенной конфигурации ACP и задачи нужны ATF_STORAGE_ROOTS с абсолютными каноническими путями webroot, private, temporary и public. Подготовить изолированные каталоги без симлинков, записи посторонними и исполнения файлов. Private и temporary вне HTTP, три рабочих корня на одном устройстве, доступны link и fsync. Только после проверки установить ATF_STORAGE_VERIFIED=true. Для D-08 проверить PHP от 8.1, память, диск, таймауты, GET_LOCK и лимиты Operations, затем ATF_STUDIO_WORKER_ENABLED=true в обоих процессах. Сами файлы ATF не удостоверяют инфраструктуру. runtime_v2_enabled и trusted_js_enabled оставить выключенными. Не запускать миграцию, публикацию или ручной обработчик.
4. Обновить страницу после штатного запуска. Отдельно проверить enabled задачи, значение флага worker в ACP и подтверждение чтения очереди за последние пять минут с тем же tid и хэшем скрипта. При отсутствии отметки проверить штатный запуск MyBB, журнал задач, конфигурацию PHP и доступ к закрытым каталогам у процесса задачи. Включённая задача сама по себе не подтверждает обработку.
5. Создать черновик из ATF Base с уникальным латинским идентификатором, открыть его, изменить color.accent, сохранить и дождаться «Сохранено». Открыть повторно, проверить значение и изолированный образец. Без назначения комплекта нажать «Собрать сохранённую версию» и открыть состояние сборки. Записать ID операции, номер снимка и diagnostic ID.
6. После очередного штатного запуска обновить состояние той же операции. Критерий успеха — done, 100%, SHA-256, успешная проверка манифеста и CSS через «Проверить результат», соответствующий цвет в изолированном образце. Для compile_preview приёмка и публикация запрещены. Проверить неизменность форума. При failed записать код, номер попытки и diagnostic ID. Если queued или running сохраняется, проверить время чтения очереди, журнал и расписание. Не присваивать статус приёмки по одному факту постановки.

Приёмка выполняется владельцем. Эта инструкция не подтверждает проверку на установленном форуме.

### Диагностика обработчика без записи

После проверки наличия таблиц подставить префикс форума и заменить 123 на ID сборки из ACP.

```sql
SELECT t.tid,t.enabled,t.lastrun,t.nextrun,h.script_hash,h.checked_at,
       UNIX_TIMESTAMP()-h.checked_at AS age_seconds
FROM mybb_tasks t LEFT JOIN mybb_af_atf_worker_health h ON h.task_id=t.tid AND h.id=1
WHERE t.file='af_atf_operations';

SELECT o.id,o.kind,o.target,o.state,o.progress,o.diagnostic_id,a.build_hash,a.css_digest
FROM mybb_af_atf_operations o LEFT JOIN mybb_af_atf_build_artifacts a
  ON a.operation_id=o.id AND a.snapshot_id=o.target AND a.input_digest=o.input_digest
WHERE o.id=123 AND o.kind IN ('compile_preview','compile_snapshot');
```

- enabled=1 относится только к расписанию. Значение ATF_STUDIO_WORKER_ENABLED в ACP должно быть логическим true. Строка «true» и число 1 недопустимы.
- Сначала сравнить script_hash с SHA-256 обоих файлов задачи. NULL означает отсутствие отчёта для данного tid. При совпадении хэшей checked_at=0 означает, что в процессе планировщика флаг не задан либо не равен true. Сверить общую конфигурацию ACP и task.php. Запуск через ACP не обновляет подтверждение.
- Возраст 0–300 секунд при ненулевой отметке подтверждает недавнее чтение очереди под блокировкой. При устаревшей отметке проверить расписание, доступ к БД, хранилище и журнал MyBB. Даже свежая отметка не гарантирует успех компиляции.
- При done и progress=100 сверить build_hash с ACP и открыть проверку результата. Отсутствующий хэш при done означает, что для данной операции и снимка не найден соответствующий артефакт. Проверка SQL не заменяет чтение манифеста и CSS в ACP.
