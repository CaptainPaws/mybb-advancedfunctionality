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
