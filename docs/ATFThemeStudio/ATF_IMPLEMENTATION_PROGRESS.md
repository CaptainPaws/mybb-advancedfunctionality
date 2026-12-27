# ATF Theme Studio · Журнал реализации

[Действующая сверка Studio Completion](#atf-ts-complete-00--сверка-main-и-утверждённой-спецификации)

## RECOVERY от main 42065223

[Обновление установленного ATF и ручная проверка закрытой сборки](README.md#atf-ts-recovery--проверка-установленного-atf-04917). Установка владельца не проверена. Актуальная оценка по коду имеет приоритет над историческими отметками.

**Решение владельца.** Промежуточная ручная приёмка перенесена на комплексную проверку [12.1](reports/12.1.md). Статусы исходников и подтверждение на WARP ведутся отдельно. Для разработки последующих этапов промежуточное развёртывание не требуется. D-05/D-08 и отдельный запрет на активацию Production Runtime, Trusted JS или удаление Legacy сохраняются.

| Этап | Оценка после статической сверки | Оставшаяся зависимость |
|---|---|---|
| 00.1–00.2 | IMPLEMENTED · карта и ADR | D-05/08 требуют проверки окружения, D-06/09 ограничивают Expert |
| 01.1 | IMPLEMENTED · идентичность, тип, pinned parent и CAS | Проверить в ACP |
| [01.2](reports/01.2.md#завершение-исходников--atf-04919) | SOURCE_COMPLETE · RU/EN в профильных панелях, разрешения, CSRF, флаги и совместимый upgrade | Ручная приёмка владельцем |
| [01.3](reports/01.3.md#завершение-инфраструктуры--atf-04919) | Исходники инфраструктуры · аудит Studio, диагностика обеих сред, метрики по запросу, восстановление и проверка сборок | D-05/D-08 и ручная проверка. Операции последующих стадий и retention остаются в своих задачах |
| [02.1](reports/02.1.md#rec-02--завершение-контракта-токенов) | SOURCE_COMPLETE · типизированная схема, наследование, ACP, CSS и семейные пакеты | Ручная приёмка владельцем |
| [02.2](reports/02.2.md#rec-02--контракты-и-рендеринг) | SOURCE_COMPLETE · версионированный реестр, примитивы, композиция, full/AJAX | Ручная приёмка владельцем |
| [02.3](reports/02.3.md#rec-02--геометрия-и-рендеринг-рамок) | SOURCE_COMPLETE · паспорта v1/v2, стыки, адаптивность, закрытый рендеринг и компилятор | Ручная приёмка владельцем |
| [02.4](reports/02.4.md#rec-02--доставка-lifecycle-и-события) | SOURCE_COMPLETE · доставка по факту рендера, Visual API, события и закрытая интерактивная проверка | Ручная приёмка владельцем |
| [03.1](reports/03.1.md#rec-03--каталог-в-acp) | SOURCE_COMPLETE · каталог ACP, неизменяемые ревизии, архивирование, карантин и оценка очистки в очереди | Физическое удаление отложено до интеграции обратного индекса резервных копий и пакетов и отдельного подтверждения владельца. Ручная проверка на 12.1 |
| [03.2](reports/03.2-svg.md#rec-03--инспекторы-и-повторная-проверка) | SOURCE_COMPLETE · очередь обработки, SVG v4, повторная инспекция, закрытый предпросмотр и штатные шрифты | D-05/D-08 перед запуском на WARP. Ручная проверка на 12.1 |
| [03.3](reports/03.3.md#rec-03--согласование-семейств) | SOURCE_COMPLETE · матрица ACP по семействам, формы поправок, закрепление defaults и граф для BuildJob | Художественные назначения владельца и проверка на 12.1 |
| [04.1](reports/04.1.md#rec-04--закреплённые-входы-и-закрытая-сборка) | SOURCE_COMPLETE · Compiler v10, неизменяемые входы, проверяемые артефакты и закрытый предпросмотр | Очередь и функциональная проверка на 12.1 после D-05/D-08 |
| [04.2](reports/04.2.md#rec-04--публикация-откат-и-safe-mode) | SOURCE_COMPLETE · защищённая публикация, откат, идемпотентное восстановление и Safe Mode | Серверные флаги выключены. Ручная проверка владельцем на 12.1 |

04.1 · 79a68fb0 подключает закрытый compile_preview к общей очереди, проверке манифеста и CSS. 07.1 · fffd7a35 связывает формы ACP с конкретным результатом. Готовность к ручной приёмке не присвоена. В 04.2 запрещена активация, в 05 остаются данные и восстановление, в 06 и 11 — интеграции владельцев поверхностей. В 07–08 не все редакторы покрывают контракты. В 09 действуют ограничения Expert и Trusted JS, в 10 ограничены переносимые зависимости и объединение правок. См. записи по задачам ниже.

## Текущий срез реализации

Статус относится к исходникам. IN_PROGRESS означает частичное покрытие. Детали изменений, проверки и оставшиеся ограничения указаны по ссылкам. Исторические статусы ниже относятся к прежней базе.

| Задача | Статус | Коммиты |
|---|---|---|
| [03.2](reports/03.2-svg.md) | IN_PROGRESS | f5a65d46, fc95bed7, d4819d5d, eaf142f7 |
| [03.3](reports/03.3.md) | IN_PROGRESS | be93299b, 61bfdf2b, 1af3d335 |
| [04.1](reports/04.1.md) | IN_PROGRESS | 59d9850a, 64fbc61c, a0291a87, c058dcc5, 79a68fb0, 524a1177 |
| [04.2](reports/04.2.md) | IN_PROGRESS | 583fc810, 768976c5, be90148f |
| [05.1](reports/05.1.md) | SOURCE_COMPLETE · Dry Run, снимки v1/v2, восстановление ATF-библиотек через CAS и возобновление по журналу | D-05/D-08 перед переносом. WARP и ручная приёмка на 12.1 |
| [05.2](reports/05.2.md) | SOURCE_COMPLETE · шесть системных снимков, закрытая сборка, закреплённые ресурсы и ссылка AFN | D-05/D-08 перед переносом. WARP и ручная приёмка на 12.1 |
| [05.3](reports/05.3.md) | SOURCE_COMPLETE · перенос предпочтений без перезаписи, гостевой формат v2 и безопасный fallback | D-05/D-08 перед переносом. WARP и ручная приёмка на 12.1 |
| [06.1](reports/06.1.md) | SOURCE_COMPLETE · SRI-предпросмотр, смена рамок, отмена и сохранение | Ручная проверка на 12.1 |
| [06.2](reports/06.2.md) | SOURCE_COMPLETE · Контракты личных областей, viewer opt-out и локальные политики AET | Активация и сброс через существующий редактор. Ручная проверка на 12.1 |
| [06.3](reports/06.3.md) | SOURCE_COMPLETE · зональная проекция AFN, визуальные параметры пресета, живой предпросмотр | Ручная проверка на 12.1 |
| [07.1](reports/07.1.md) | SOURCE_COMPLETE · общая история черновика, проверенный комплект в мастере, сравнение и повторный CAS | Ручная проверка на 12.1 |
| [07.2](reports/07.2.md) | SOURCE_COMPLETE · материалы, рецепты и рамки с закреплёнными ресурсами, каталог и визуальный выбор | Ручная проверка на 12.1 |
| [07.3](reports/07.3.md) | SOURCE_COMPLETE · Component Playground и 12 сценариев Forum Preview, реальный viewport и безопасные данные | Ручная проверка на 12.1 |
| [08.1](reports/08.1.md) | SOURCE_COMPLETE · Token Manager и инспектор родительской цепочки | Ручная проверка на 12.1 |
| [08.2](reports/08.2.md) | SOURCE_COMPLETE · компоновка, состояния, адаптивные правила и дерево слотов | Ручная проверка на 12.1 |
| [08.3](reports/08.3.md) | SOURCE_COMPLETE · Animation Studio, визуальные политики AFN, Appearance и Element, диагностика | Ручная проверка на 12.1 |
| [09.1](reports/09.1.md) | SOURCE_COMPLETE · вложенная декларативная декоративная разметка, редактор и закрытый предпросмотр; ручная проверка на 12.1 | aba97e6e, 29daef55, e0b839ae, 86e3ee03, ebe79829, bf279f55 |
| [09.2](reports/09.2.md) | SOURCE_COMPLETE · гейт обязательных условий изоляции Trusted Code Preview, безопасный отказ ATF_PREVIEW_NOT_ISOLATED, статус в ACP; исполнение закрыто до подтверждения D-09; ручная проверка на 12.1 | 4807a555, e5eea4ac, 7fee4140 |
| [09.3](reports/09.3.md) | SOURCE_COMPLETE · расширенный Conflict Inspector: восемь свойств, каскадный источник, предупреждение о ручном переопределении в Easy/Advanced; ручная проверка на 12.1 | 193dfed1, d159b791, 052dd101 |
| [10.1](reports/10.1.md) | IN_PROGRESS | 1df4e974, 2e719ff2 |
| [10.2](reports/10.2.md) | IN_PROGRESS | 45a96083 |
| [10.3](reports/10.3.md) | IN_PROGRESS | 0bef826f, bd5de742, f133fe2d |
| [11.1](reports/11.1.md) | IN_PROGRESS | 41eccfbc, 06c39c0a, 77275f9d, 153d8896, 5d24530c, b0e982af, 1bf0a7ae |
| [11.2](reports/11.2.md) | BLOCKED | Требуется отдельное разрешение на удаление Legacy |
| [12.1](reports/12.1.md) | BLOCKED | Требуются результаты владельца по обеим матрицам; план приёмки подготовлен: [ATF_MANUAL_ACCEPTANCE_PLAN.md](ATF_MANUAL_ACCEPTANCE_PLAN.md) |

Открытые работы по исходникам включают восстановление конфигурации при миграции, полное сопоставление оформления AFN, Appearance и AET, общий редактор всех секций и диагностику вычисленных стилей, перенос графа ресурсов и расширение адаптеров 11.1. Для 03.3 нужны подтверждённые сочетания ресурсов шести семейств. Условия D-05/08/09 остаются в силе. Production Runtime и Trusted JS выключены.

Для изменений от 1bc091a8 до f5195824 выполнены git diff --check, точечные php -n -l (48 PHP, временный PHP 8.4.27) и node --check (3 JS). Ранние записи об отсутствии PHP CLI отражают состояние до получения временного бинарника. Тесты не запускались. Установка, применение миграций и ручная приёмка не выполнялись.

## История · main 2a0dc52f


35 задач по [плану](ATF_IMPLEMENTATION_ROADMAP.md). Неперечисленные задачи PENDING с зависимостями плана. Все строки ATF-TS, изменены журнал, связанный отчёт и указанные файлы. Проверка каждой записи — git diff --cached --check. Installed и ручная приёмка не подтверждены.

| ID | Статус | Результат и файлы | Зависимость / ограничение | Коммит |
|---|---|---|---|---|
| [00.1](reports/00.1.md) | AWAITING_MANUAL_ACCEPTANCE | Карта VF, git diff --stat от аудита | Нет, DB overrides неизвестны | ef63a4e6 |
| [00.2](reports/00.2.md) | AWAITING_MANUAL_ACCEPTANCE | D-01–09, схема и API | 00.1, активация по условиям ADR | d720dcbc |
| [01.1](reports/01.1.md) | IMPLEMENTED | ATF src/Contracts/SchemaRegistry.php, src/Families/Family.php | 00.2, без DDL, lookup и resolver внедряются вызывающим кодом, php -l недоступен | 2c9475d2 |
| [01.2](reports/01.2.md) | IMPLEMENTED | ATF admin.php, manifest.php, adaptivethemeframework.php, src/{Contracts/RuntimeV1,Application/StudioV1,Infrastructure/FamilyStore,Infrastructure/StudioSchema}.php | 01.1, схема выключена, без php -l | 0562718f |
| [01.3](reports/01.3.md) | IMPLEMENTED | ATF manifest.php, tasks/af_atf_operations.php, src/Application/{StudioV1,Recovery}.php, src/Infrastructure/{Operations,Storage,FamilyStore,StudioSchema}.php | 01.1–2, D-05/08 до запуска, без php -l | ae55d59d |
| [02.1](reports/02.1.md) | IMPLEMENTED | ATF src/{Families/Inheritance,Infrastructure/FamilyStore,Tokens/Resolver}.php | 01.1, карта core, расширение по компонентам, без php -l | 939da04d |
| [02.2](reports/02.2.md) | IMPLEMENTED | ATF src/{Components/VisualContract,Contracts/RuntimeV1}.php | 02.1, только presentation, без php -l | fc6b2715 |
| [02.3](reports/02.3.md) | IMPLEMENTED | ATF src/{Frames/Geometry,Contracts/RuntimeV1}.php | 02.2, без визуальной проверки и php -l | d8b335dd |
| [02.4](reports/02.4.md) | IMPLEMENTED | ATF assets/studio-visual.{js,css}, src/{Components/VisualContract,Contracts/RuntimeV1,Runtime/VisualAssets}.php | 02.2–3, выдача отключена, без php -l | 1b9f49ed |
| [03.1](reports/03.1.md) | IMPLEMENTED | ATF src/{Assets/Catalog,Assets/CatalogSchema,Infrastructure/StudioSchema}.php | 01.3 и 02.3, только impact для удаления, без php -l | da0c6a72 |
| [03.2](reports/03.2-svg.md) | IN_PROGRESS | ATF src/{Application/StudioV1,Assets/Media,Assets/SvgInspector,Assets/CatalogSchema,Infrastructure/Storage}.php, tasks/af_atf_operations.php | 03.1, карантин и raster, обработка расширенного подмножества SVG и допуск ревизий, без php -l | 9d3f087d |
| [03.3](reports/03.3.md) | BLOCKED | ATF src/Assets/{Compatibility,CatalogSchema}.php, фильтр и fallback | 03.1 и 03.2, без подтверждённых входов и php -l | d11ea358 |

Дополнение 03.3 — ATF src/Assets/{Catalog,CatalogSchema,Compatibility}.php и src/Application/StudioV1.php. Review CAS и аудит в коммите с темой ATF-TS-03.3 Record artistic reviews. Проверка git diff --cached --check. Статус BLOCKED сохраняется.

## Продолжение

Ветка atf-studio. Сначала 03.2, затем 03.3. Сверить D-05/08/09 перед активацией. Не подавать private/isolated/review в опубликованные сборки. После получения проверенных ресурсов построить технические записи и проверить defaults. 04.1 зависит от 03.3, оставшиеся 23 задачи 04.1–12.1 ожидают этой цепочки. PHP CLI в исходной среде отсутствовал. Все проверки установленной системы и ручная приёмка остаются владельцу.

### Уточнение 03.2 · шрифты AE

[03.2-fonts](reports/03.2-fonts.md) — адаптер IMPLEMENTED, запись историческая, актуальный статус в таблице. Актуальные D-03/D-06/D-09, список файлов, ограничения и ручные проверки в отчёте. База 69b47c8e, git diff --cached --check, без PHP CLI. По сравнению с исходным отчётом Studio больше не принимает шрифты в карантин, источник только AE. Коммит ATF-TS-03.2 Share the Advanced Editor font catalog.

03.2 · 0533c6b2 — единый каталог и ссылки. Дополнение A89/A92 IMPLEMENTED в части инспекции cmap 4/12 и обновления кэша AE. Изменены ATF src/Assets/FontCoverage.php, admin.php, manifest.php, AE admin.php, advancededitor.php, техническая архитектура §8, [отчёт](reports/03.2-fonts.md) и журнал. Проверки git diff --check, git status --short. CLI PHP недоступен. Для WOFF2 возвращается unknown. Согласование пакетов не получено. Следующая работа 03.2, затем 03.3 согласно зависимостям плана.

03.2 · модель ACP IMPLEMENTED. Проверки через штатный MyBB ACP, обновление регистрации AF и отказ при отсутствии точного разрешения. Файлы, ручная приёмка и ограничения перечислены в [отчёте](reports/03.2-acp.md). Коммит с темой ATF-TS-03.2 Use native MyBB ACP permissions. Решение владельца отражено в новом отчёте.

Решение владельца по 03.2. SVG-санитайзер согласован, расширенная диагностика WOFF2 опциональна. Источник шрифтов AF_LocalFonts, права через ACP MyBB. Актуальные ограничения и реализация описаны в [отчёте](reports/03.2-svg.md).

03.2 · IN_PROGRESS. Media.php и SvgInspector.php поддерживают локальные градиенты и переписывание ID в закрытой производной. Коммит ATF-TS-03.2 Validate and namespace SVG gradients. Проверка git diff --cached --check. Следом повторная обработка isolated и допуск каталога.

03.2 · IN_PROGRESS. Media.php и StudioV1.php добавляют повторную обработку isolated через POST media.reprocess_svg владельцем загрузки с studio.assets и CSRF. Worker обновляет запись только при совпадении исходного состояния и digest. Git diff --cached --check. Следующий участок 03.2 — допуск проверенной производной в каталог.

03.2 · IN_PROGRESS. Catalog.php и StudioV1.php добавляют media.admit с studio.assets, CSRF, CAS и сверкой закрытой производной. Результат validated хранится отдельно от публичной доступности. Проверка git diff --cached --check.

03.2 · закрытый инспектор и общий контроль конечной производной в ATF admin.php, manifest.php, src/Assets/{Media,Catalog}.php. Проверка git diff --cached --check. Ссылки на локальные градиенты поддержаны. Допуск более сложных конструкций SVG остаётся IN_PROGRESS. Публикация через сборку отключена.

03.2 · SvgInspector.php расширен ограниченными clipPath, mask и symbol/use, с проверкой типов целей и запретом рекурсии. Проверка git diff --cached --check, коммит ATF-TS-03.2 Validate typed local SVG references. Публикация под контролем этапа 04.2.

03.3 · IN_PROGRESS на уровне независимого контракта. StudioV1.php и Assets/{Catalog,Compatibility}.php добавляют техническую подготовку, проверку AFN и проверку комплекта для сборки. Нет смены публичной активной сборки. Проверка git diff --cached --check, коммит ATF-TS-03.3 Prepare technical compatibility and verify build defaults.

03.3 · Family.php, FamilyStore.php и StudioV1.php сохраняют проверенный комплект ревизий в черновике через families.defaults. Требуются studio.assets, studio.edit, CSRF и CAS. Публикация должна повторно сверить комплект. Проверка git diff --cached --check.

04.1 · IN_PROGRESS, независимая часть. src/Build/Compiler.php генерирует проверенные CSS и канонический манифест для закреплённых входов. [Отчёт](reports/04.1.md). Проверка git diff --cached --check. Коммит ATF-TS-04.1 Add deterministic compiler core. Входы полного графа и операция очереди следуют после завершения контрактов 03.

04.1 · IN_PROGRESS. BuildJob, StudioV1, StudioSchema и задача MyBB фиксируют снимок, проверяют дайджест входов и сохраняют закрытые артефакты. Коммит ATF-TS-04.1 Queue compilation of immutable family snapshots. Проверка git diff --cached --check.

04.1 · BuildJob.php и Compiler.php фиксируют определения компонентов, геометрию и политику в манифесте v2 и проверке входов очереди. git diff --cached --check. Статус IN_PROGRESS.

04.2 · независимая часть IN_PROGRESS. ArtifactVerifier.php повторно проверяет сохранённые CSS и манифест, канонический хэш сборки, MIME и размер. BuildJob использует проверку перед успешным завершением операции. Публичный указатель и ручная приёмка не затронуты. Проверка git diff --cached --check.

04.1 · BuildJob учитывает явные resourceRevisionId из разрешённой конфигурации, проверяет наличие всех корней и сверяет закрытые файлы графа по digest. Проверка git diff --cached --check. Статус IN_PROGRESS.

04.2 · Acceptance.php, StudioSchema, StudioV1 и регистрация прав AF добавляют POST build.accept с CSRF и штатным разрешением atf_studio_accept. Запись привязана к точному хэшу успешно завершённой операции и проверенным закрытым артефактам. Повторный запрос сохраняет первоначального принимающего. Публичный указатель не изменяется. Проверка git diff --cached --check. Статус IN_PROGRESS.

03.2 · TS-A98, src/Assets/SvgInspector.php. До четырёх фильтров с одной матрицей насыщенности 0–1 и восьми применений к фигурам. Проверить переписывание ссылок и отказ для цепочек и внешних URL. Встроенные изображения запрещены. Публичная выдача зависит от 04.2. Проверка git diff --cached --check. [Отчёт](reports/03.2-svg.md).

03.3 · TS-A20–26, A83, src/Assets/Catalog.php. Матрица сверяет текущую ревизию AFN один раз на выборку и исключает архивные и карантинные зависимости. Проверить fallback без перезаписи сохранённого выбора. Художественные решения шести семейств ещё нужны. Проверка git diff --cached --check. [Отчёт](reports/03.3.md).

04.1 · TS-A158/164, src/Build/{BuildJob,Compiler,Acceptance}.php. Манифест v3 фиксирует цели, роли и обязательность связей. Лимиты реализации 8192 связи и 64 уровня. Проверить цикл, отсутствующую вершину и изменение графа перед приёмкой. Для v2 требуется новая сборка. Проверка git diff --cached --check. [Отчёт](reports/04.1.md).

04.2 · IN_PROGRESS TS-A19/165–168. src/Build/Publication.php, Application/StudioV1.php, Infrastructure/{StudioSchema,Storage}.php. Новая таблица af_atf_publications при установке схемы. POST build.publish и build.rollback сверяют поколение, приёмку и граф. Проверить конфликт, неопределённый COMMIT и откат к предыдущей операции. Выдача ограничена CSS, нужна доставка media и Safe Mode. Runtime заблокирован. Проверка git diff --cached --check. [Отчёт](reports/04.2.md).

05.1 · IN_PROGRESS TS-A138–140. src/Migration/Inventory.php и Application/StudioV1.php. GET migration.plan даёт сводку без содержимого, POST migration.snapshot требует security, CSRF и актуальный digest. Проверить отказ при изменении источника и повторный снимок. Переключение хранилища и восстановление ещё не реализованы. Проверка git diff --cached --check. [Отчёт](reports/05.1.md).

05.2 · IN_PROGRESS TS-A128–130. src/Migration/{Inventory,SystemSeeds}.php, Families/Family.php, Application/StudioV1.php. migration.seed требует security и create, сверяет архив, сохраняет профиль с хэшами CSS и спрайтов и создаёт системные записи без активации. Проверить повтор, конфликт и Gothic baseline. Ревизии библиотек и художественная матрица остаются открыты. Проверка git diff --cached --check. [Отчёт](reports/05.2.md).

05.3 · IN_PROGRESS TS-A131/132. src/Migration/Preferences.php, Application/StudioV1.php, Infrastructure/StudioSchema.php, adaptivethemeframework.php, assets/presentation-preferences.js. POST migration.preferences по 100 записей с курсором в новую af_atf_user_family_preferences. Нужны регистрации UUID ресурсов. Гостевое копирование под выключенным ATF_GUEST_PREFERENCE_MIGRATION. Проверить повтор и вход без замены выбора. node --check пройден. Проверка git diff --cached --check. [Отчёт](reports/05.3.md).

06.1 · IN_PROGRESS A27–31. src/Runtime/Appearance.php, Contracts/RuntimeV1.php и Assets/{Catalog,Compatibility}.php. Проверить приоритет даже пустого аккаунта, возврат в семейство, отказ при неоднозначности UUID и минимальное движение. Требуется подключение индекса сборки и панели Menu. Проверка git diff --cached --check. [Отчёт](reports/06.1.md).

06.2 · IN_PROGRESS A14–16/62–63. src/Contracts/RuntimeV1.php. Проверить opt-out, отсутствие права, postbit без анимации и локализацию оформления листа. Подключение поставщиков Appearance и AET ожидает интеграции. Проверка git diff --cached --check. [Отчёт](reports/06.2.md).

06.3 · IN_PROGRESS A24/61/135. src/Assets/{HeaderAppearance,Catalog}.php и Build/BuildJob.php. Адаптер v1 переносит визуальные параметры баннера и фокус для устройств в закрытый манифест. Проверить изменение published, отключение AFN и отсутствие текста. Патчи композиции блоков ещё не покрыты. Проверка git diff --cached --check. [Отчёт](reports/06.3.md).

07.1 · IN_PROGRESS A43–44/49–52. admin.php, assets/studio-workspace.js, src/Application/{Workspace,StudioV1}.php, Families/Family.php и Infrastructure/FamilyStore.php. Три варианта создания, история, CAS и автосохранение имени и токенов. Проверить конфликт двух редакторов и ввод во время записи. Вывод ограничен первыми 200 ревизиями. node --check пройден. Проверка git diff --cached --check. [Отчёт](reports/07.1.md).

07.2 · IN_PROGRESS A20–26/81–83. src/Application/Workspace.php, Assets/{Catalog,Compatibility}.php и assets/studio-workspace.js. Проверить выбор трёх ревизий, отказ при отзыве и сборку после автосохранения. Редакторы рамок и материалов открыты. node --check пройден. Проверка git diff --cached --check. [Отчёт](reports/07.2.md).

07.3 · IN_PROGRESS A179–180. src/Application/{Workspace,StudioV1,Playground}.php, Components/VisualContract.php, inc/plugins/advancedfunctionality.php. Для Playground нужны preview_enabled и отдельное разрешение ACP. Проверить состояния, ширины, отсутствие скриптов и доступа к ACP. Исправлена разметка кнопки сборки. Forum Preview и оформление черновика ещё не подключены. Проверка git diff --cached --check. [Отчёт](reports/07.3.md).

08.1 · A53–54, src/Infrastructure/FamilyStore.php и Application/Workspace.php. Advanced использует Resolver для выбранной цепочки, показывает сохранённые значения до палитры, источники и разрешённые ссылки. Проверить сброс, недопустимый тип и цикл. После сохранения обновить страницу для пересчёта инспектора. Проверка git diff --cached --check. [Отчёт](reports/08.1.md).

08.2 · IN_PROGRESS A55–59. src/Components/Layout.php, Application/{Workspace,StudioV1}.php, Families/Family.php, Infrastructure/FamilyStore.php и Build/Compiler.php. Редактор показывает состав слотов и сохраняет одну комбинацию состояния и варианта на ширину. Проверить перенос и фокус. Изменение порядка слотов не разрешено текущим контрактом. Проверка git diff --cached --check. [Отчёт](reports/08.2.md).

08.3 · IN_PROGRESS A60/64. assets/studio-visual.js, src/Application/Workspace.php. Проверить остановку вне экрана, смену reduced motion и контраст до наложения палитры. Прозрачные цвета требуют проверки композита. Панель сценариев анимации ещё не завершена. node --check пройден. Проверка git diff --cached --check. [Отчёт](reports/08.3.md).

09.1 · IN_PROGRESS A65–68. src/Application/{Expert,Workspace,StudioV1}.php. expert_mode_enabled разрешает отдельные инструменты при наличии соответствующих прав. Проверить неизменяемость CSS и карантин SVG. D-06 называет CSS-парсер кандидатом, согласованная библиотека отсутствует. Произвольный CSS закрыт, редактор шаблонов не завершён. Проверка git diff --cached --check. [Отчёт](reports/09.1.md).

09.1 · SOURCE_COMPLETE TS-A73/A103–104, ветка atf-ts-09-1-declarative-markup (e0b839ae, 86e3ee03, ebe79829, bf279f55). src/Components/DecorMarkup.php, Application/{Expert,StudioV1,Playground}.php, Components/VisualContract.php, Families/Family.php, Build/{Compiler,BuildJob}.php, Infrastructure/FamilyStore.php, manifest.php. Необязательное дерево decoration в записи шаблона версии 1: обёртки div/span/section, экранируемый текст, ссылки на зарегистрированные слоты; лимиты 64 узла, глубина 8, текст 200 символов, вход 8192 байт; только контракты v2 criticality presentation. Проверка при сохранении, компиляции, восстановлении и рендере; защищённые слоты и действия сохраняются. PHP CLI недоступен, синтаксис проверен чтением; git diff --check чистый. Ручная приёмка 12.1. [Отчёт](reports/09.1.md).

09.2 · SOURCE_COMPLETE A69–71/108, ветка atf-ts-09-2-trusted-preview (e5eea4ac, 7fee4140). src/Application/{Recovery,StudioV1,ScriptTrust,Diagnostics}.php, Runtime/{VisualAssets,Safety}.php и Infrastructure/StudioSchema.php. Добавлена af_atf_script_trust. Проверить отзыв и ATF_SAFE_MODE extensions_off, previous, base. Разрешение заблокировано runtime gate. ScriptTrust::previewStatus() явно оценивает шесть обязательных условий изоляции (D-05, Safe Mode normal, отдельный флаг владельца, структурно корректный несвязанный HTTPS origin ATF_TRUSTED_PREVIEW_ORIGIN, подтверждение развёртывания ATF_TRUSTED_PREVIEW_VERIFIED, ATF_TRUSTED_JS_VERIFIED); по умолчанию отказ ATF_PREVIEW_NOT_ISOLATED со списком невыполненных условий в диагностике ACP. Отзыв не зависит от изоляции. Изолированный origin не подтверждён, транспорт исполнения и одноразовый токен не реализованы, запуск скриптов закрыт. PHP CLI недоступен, синтаксис проверен чтением; git diff --check чистый. Ручная приёмка 12.1. [Отчёт](reports/09.2.md).

09.3 · SOURCE_COMPLETE A74–76, ветка atf-ts-09-3-conflict-inspector (193dfed1, d159b791, 052dd101). assets/studio-visual.js, assets/studio-workspace.js, assets/studio-workspace.css, src/Application/{Playground,Workspace}.php, manifest.php. Редактор JSON ограничен токенами, сохраняет остальные разделы модели и общую историю. Инспектор охватывает восемь свойств, включая размерные; победитель определяется каскадом (!important, приближённая специфичность, порядок), подтверждение ограничено наблюдаемым эффектом и нормализацией (для нецветовых — абсолютные px), остальное обозначается потенциальным. В Easy/Advanced у токена появляется предупреждение о влиянии ручного CSS-переопределения с модулем-источником. Гейт Trusted Code Preview не затронут, D-09 открыт. PHP CLI и node недоступны: синтаксис проверен чтением; git diff --check чистый. Ручная приёмка 12.1. [Отчёт](reports/09.3.md).

10.1 · IN_PROGRESS A109–111. admin.php, src/Packages/PalettePack.php, Application/{StudioV1,Workspace}.php. Небольшой Palette Pack без внешних зависимостей, версия 1, только разрешённые цвета, ZipArchive и закрытый staging. Проверить состав и суммы после скачивания. Другие типы, Linked и подпись не реализованы. Проверка git diff --cached --check. [Отчёт](reports/10.1.md).

10.2 · IN_PROGRESS A114–116. src/Packages/PalettePack.php, Application/{StudioV1,Workspace}.php. Только несжатые три записи до 8 КиБ каждая, архив до 64 КиБ. Проверить повторную загрузку с digest, подмену, конфликт версий и неизменность активной сборки. Импорт графов ресурсов ещё не реализован. Проверка git diff --cached --check. [Отчёт](reports/10.2.md).

10.3 · IN_PROGRESS A119/122–123. src/Infrastructure/{StudioSchema,FamilyStore}.php и Application/StudioV1.php. af_atf_palette_imports фиксирует манифест и базовые значения в той же транзакции. Проверить односторонние изменения и конфликт 409. Полный Backup и обновление других пакетов открыты. Проверка git diff --cached --check. [Отчёт](reports/10.3.md).

11.1 · IN_PROGRESS A–G. src/Components/{VisualContract,ComponentCoverage}.php, Application/Workspace.php, manifest.php и нативные точки рендера MyBB/menu/fastnews/kb/shop/inventory/charactersheets/ACS. Контракт v2: 15 поверхностей Adapter, 5 исключений Legacy, знаменатель 20. Источник af_atf_surface_attributes, выдача выключена по умолчанию. Диагностика покрытия и локализация RU/EN в Workspace. Матрица обратных ссылок 11.1-G: читатель v1 fastnews подключён с 10.3, новые регистрации не потребовались, физическая очистка закрыта. Игровые функции, права и контролы защищены; Legacy не удалялся. PHP CLI недоступен; проверка git diff --check. Приёмка владельцем по каждой поверхности ожидается, Verified не присвоен. [Отчёт](reports/11.1.md).

07.2 · A81–83, src/Application/{AssetManager,Workspace,StudioV1}.php. В выбранном семействе доступны создание ресурса, добавление ревизий палитры, фона и шапки, техническая проверка и отдельное решение по ревизии. Проверить права и конкурентную запись. Показаны последние 100 ресурсов и ревизий. Проверка git diff --cached --check. [Отчёт](reports/07.2.md).

04.2 · A97–98/165–168. src/Build/{BuildJob,Compiler,Publication}.php и Infrastructure/Storage.php. Манифест v4 связывает UUID и паспорта производных, публикация повторно проверяет их и меняет статусы в транзакции указателя. Старые сборки пересобрать до приёмки. Проверить отказ при несоответствии MIME, хэша или размера. Требуется подтверждённое безопасное обслуживание публичных файлов. Runtime выключен. Проверка git diff --cached --check. [Отчёт](reports/04.2.md).

04.2 · A77/165–168. src/Application/{BuildPanel,Workspace,StudioV1}.php, Infrastructure/Operations.php и Build/Acceptance.php. ACP показывает 50 последних операций, позволяет отменить собственную ожидающую сборку и сверяет источник снимка. Проверить права, изменение черновика и ожидаемое поколение. Приёмка не выполнялась. Проверка git diff --cached --check. [Отчёт](reports/04.2.md).

06.1 · A20–28. src/Build/{BuildJob,Publication}.php, Infrastructure/StudioSchema.php. В af_atf_appearance_index сохраняются только проверенные варианты и defaults по операции. При повторном UUID отдаётся закреплённая ревизия по умолчанию либо последняя одобренная. Проверить отзыв и повторную сборку. Лимит 256 вариантов. Проверка git diff --cached --check. [Отчёт](reports/06.1.md).

06.1 · A27–31. ATF src/Runtime/Panel.php, assets/presentation-preferences.js, adaptivethemeframework.php, forum-style.php и AdvancedMenu advancedmenu.php. При наличии активного индекса и runtime_v2_enabled панель сохраняет UUID, семейство и движение. Проверить отмену, сброс, конфликт, гостя и вход. Публичное применение вариантов ещё не включено. node --check пройден. Проверка git diff --cached --check. [Отчёт](reports/06.1.md).

06.1 · A27/131. src/Runtime/Panel.php и assets/presentation-preferences.js. Сохранить недоступный UUID можно только при его совпадении с прежним значением. Сброс оставляет исходные данные миграции. Проверить смену движения при карантине фона. node --check пройден. Проверка git diff --cached --check. [Отчёт](reports/06.1.md).

05.2 · A128–130. src/Migration/{Library,Inventory,Preferences}.php, Assets/{Catalog,Media}.php и Application/StudioV1.php. POST migration.library принимает sourceDigest и cursor. Для фона дождаться review и повторить курсор. Проверить сохранение параметров, повтор, коллизию и неподдерживаемые GIF. Метаданные прав неизвестны, необходима проверка лицензий. Автоматического разрешения совместимости нет. Проверка git diff --cached --check. [Отчёт](reports/05.2.md).

07.2 · A45–52/60. src/Application/{RecipeEditor,Workspace,StudioV1}.php, Components/Recipe.php, Frames/Geometry.php, Families/Family.php, Infrastructure/FamilyStore.php и Build/BuildJob.php. Общие материалы, параметры движения, безопасная область, детали JSON и проверка стыков. Проверить сброс, разные размеры и совместное использование рецепта. Интерактивный выбор деталей на холсте не реализован. Проверка git diff --cached --check. [Отчёт](reports/07.2.md).

07.3 · A179–180. src/Application/{Workspace,Playground}.php и assets/studio-workspace.js. Штатный профиль получает только подготовленные поля, включая длинный текст. Цветовые литералы обновляются в sandbox. Проверить ширины и отсутствие сетевых запросов. Полный набор маршрутов и предпросмотр наследуемых изменений в реальном времени открыты. node --check пройден. Проверка git diff --cached --check. [Отчёт](reports/07.3.md).

05.1 · A138–140. src/Migration/Journal.php, Infrastructure/StudioSchema.php, Application/{StudioV1,Workspace}.php. af_atf_migrations хранит M1–M4 по версии и digest. Теперь cursor определяет сервер, каждому POST нужен sourceDigest. Проверить прерывание, повтор и конкуренцию. Старый источник продолжает работать, удаление и cutover не выполнялись. Проверка git diff --cached --check. [Отчёт](reports/05.1.md).

10.3 · A122. src/Packages/Backup.php, Application/{StudioV1,Workspace}.php, Infrastructure/{FamilyStore,StudioSchema}.php и tasks/af_atf_operations.php. Новые af_atf_backups и af_atf_backup_blobs. Снимок с историей, настройками библиотек, матрицей и ссылками на локальные файлы. Восстановление только выбранного черновика с тем же UUID, родителем, шаблонами и расширениями. Проверить отказ для чужой копии и устаревшей версии. Нет переноса бинарных файлов на другой сервер. Проверка git diff --cached --check. [Отчёт](reports/10.3.md).

03.2 · A98. src/Assets/{Media,SvgInspector}.php и Application/AssetManager.php. v3 отделяет операции новой политики от v2. Старые производные проходят повторную проверку при чтении. Проверить изолированные SVG, пустые определения и ссылки инспектора. Проверка git diff --cached --check. [Отчёт](reports/03.2-svg.md).

04.1 · A89/92/158. src/Build/BuildJob.php. Сверка ролей, поставщика и хэшей AF_LocalFonts при фиксации и повторном чтении входов. Проверить замену файла между постановкой и исполнением. Бинарные шрифты не копируются. Проверка git diff --cached --check. [Отчёт](reports/04.1.md).

06.2 · A14–16/62–63. ATF adaptivethemeframework.php, src/Runtime/Panel.php и assets/presentation-preferences.js, AdvancedAppearance advancedappearance.php, AdvancedElementTheme advancedelementtheme.php. За выключенным флагом Runtime скрываются стили других пользователей и ограничиваются эффекты. Проверить гостя, аккаунт и сохранение прав на слоты. node --check пройден. Проверка git diff --cached --check. [Отчёт](reports/06.2.md).

03.3 · A20–26. src/Assets/{Catalog,Compatibility}.php. Один рекурсивный запрос на матрицу, отдельные группы по корневой ревизии, отсутствующий корень недоступен. Проверить общую зависимость и карантин одной из ветвей вручную. Проверка git diff --cached --check. [Отчёт](reports/03.3.md).

04.1 · A158/164. src/Build/{BuildJob,Compiler,Publication}.php и Runtime/Panel.php. v5 генерирует правила вариантов и относительные имена проверенных файлов. Публикация фиксирует граф в resource_refs. Проверить карантин и привязку к поколению. Версия v4 требует пересборки. Проверка git diff --cached --check. [Отчёт](reports/04.1.md).

06.1 · A27–31/164. ATF forum-style.php, assets/presentation-preferences.js, src/{Runtime/Panel,Build/Compiler,Components/Layout}.php. Индекс кэшируется в запросе, ссылка с SRI только для public внутри webroot, отдельный атрибут идентичности сборки не меняет старую геометрию. Проверить fallback и отключённый режим. Runtime не активирован. node --check пройден. Проверка git diff --cached --check. [Отчёт](reports/06.1.md).

05.2 · A128–130. src/Build/{BuildJob,Acceptance,Publication}.php, Application/{StudioV1,Workspace}.php. build.system доступен с security, assets и edit. Сверяются последняя версия, закрытый профиль и проверенный комплект. Проверить отказ устаревшего снимка и неизменность исходного seed. Публикация выключена. Проверка git diff --cached --check. [Отчёт](reports/05.2.md).

09.1 · A72–73. src/Application/{Expert,StudioV1}.php, Assets/Media.php, Components/Layout.php, Families/Family.php, Infrastructure/FamilyStore.php, Build/Compiler.php. Только перестановка всех объявленных слотов presentation, повторная проверка контракта перед компиляцией. Проверить дубликат, удаление и запрет protected. SVG очищается worker без исполнения кода в ACP. Проверка git diff --cached --check. [Отчёт](reports/09.1.md).

09.1 · Дополнение TS-A73/A103. Декоративное дерево decoration сохраняется рядом со slots и проверяется по реестру; закрытый предпросмотр Playground и диалог отображают вложенную композицию, для декорированных шаблонов плоские правила порядка слотов не генерируются. Раздел отчёта «Вложенная декларативная декоративная разметка». [Отчёт](reports/09.1.md).

10.1 · A109–116. admin.php, src/Packages/{ThemePack,FamilyPayload}.php (ранее PalettePack), Infrastructure/{StudioSchema,FamilyStore}.php, Families/Family.php и Application/{StudioV1,Workspace}.php. Снимок разрешённых токенов, материалов, геометрии и компонентов. Зависимости UUID и digest закрепляются для нового черновика, defaults требуют отдельной проверки. Новая af_atf_family_imports. Проверить чужой UUID и конфликт slug. Шрифты, шаблоны и расширения исключены с отказом. Проверка git diff --cached --check. [Отчёт](reports/10.1.md).

10.3 · TS-A123. src/Application/{Workspace,StudioV1}.php и src/Packages/FamilyPayload.php. Последние 100 импортов с лицензией, временем UTC, версиями, UUID и SHA-256. Для палитры нужна цель, для семейства доступна пустая Studio. Экспорт ссылок только available. Проверить вручную пустую библиотеку и историю повторного импорта. Проверка git diff --cached --check. [Отчёт](reports/10.3.md).

08.3 · TS-A60. src/Application/RecipeEditor.php, assets/studio-workspace.js. Один образец opacity, запуск вручную с visible, hover или focus. Отмена при скрытии документа, сворачивании, изменении, выходе из области IntersectionObserver. node --check. Вручную сверить триггеры, reduced motion и остановку. Проверка git diff --cached --check. [Отчёт](reports/08.3.md).

08.2 · 08.2 и 09.1. src/Application/{Workspace,Expert}.php. Для каждой ширины свой набор полей, источник и явный сброс. Шаблон показывает эффективный порядок. Вручную проверить повторное открытие и возврат к родителю. Проверка git diff --cached --check. [Отчёт](reports/08.2.md).

05.1 · src/Migration/Journal.php, Infrastructure/StudioSchema.php и Application/Workspace.php. Отдельные события started, processed и ошибки с безопасным кодом. Подтверждённая позиция остаётся в af_atf_migrations. Перед M4 сверяются приватный архив и источники M1. Требуется обновление схемы. Вручную проверить повтор после прерывания и смену источника. Проверка git diff --cached --check. [Отчёт](reports/05.1.md).

05.3 · TS-A131/132. src/Migration/{Journal,Preferences}.php и Infrastructure/StudioSchema.php. Неизвестное семейство сохраняется в af_atf_pending_preferences. В конце прохода awaiting_mapping позволяет повторить обход M4. Изменившийся оригинал требует явного решения. Без замены существующих предпочтений Studio. Проверить повтор M4 после регистрации семейства и последующей правки пользователя. Проверка git diff --cached --check. [Отчёт](reports/05.3.md).

05.3 · TS-A131. src/Migration/Preferences.php. Ожидающие записи выбираются одним LEFT JOIN с блокируемой группой. Проверить группу со смешанными состояниями. Проверка git diff --cached --check. [Отчёт](reports/05.3.md).

ATF-TS-01.2 · RECOVERY · manifest, bootstrap 0.49.17, admin, StudioSchema, StudioV1 и Workspace. Права выдаются штатно через MyBB. Отдельный POST security с CSRF для существующей установки. Установка и активация создают недостающие таблицы. При новом создании строка задачи включена, прежнее состояние сохраняется AF. IN_PROGRESS до сквозной проверки очереди. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-01.3 · RECOVERY · QueueReadiness, Operations, task, Workspace, BuildPanel, StudioV1. При выключенной или отсутствующей задаче, устаревшем файле и просрочке есть указания в ACP. Worker явно загружает ATF. D-05/08 остаются обязательными, Expert закрыт по умолчанию по D-09. IN_PROGRESS. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-04.1 · RECOVERY · BuildJob, Compiler, BuildPanel, StudioV1 и af_atf_operations. compile_preview использует тот же снимок, архив и ArtifactVerifier. Только для custom без назначенных ресурсов. Acceptance и Publication требуют compile_snapshot. Вручную проверить завершение и чтение CSS по digest. IN_PROGRESS. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-04.1 · К записи c058dcc5 с описанием относятся исходники этого коммита. Закрытая сборка проверяется через ACP с правом preview. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-01.3 · QueueReadiness, Workspace, Operations, StudioSchema и задача. Одна отметка af_atf_worker_health с tid, хэшем скрипта и временем только после чтения очереди под блокировкой. Для постановки нужен запуск за 300 секунд. Приёмка требует done и проверки артефактов. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-07.1 · RECOVERY · admin, FamilyStore, Workspace, BuildJob, BuildPanel. После POST доступны GET-ссылки на нужный черновик и операцию, включая ревизии за пределами первой страницы. Образец закрытой сборки выводится в sandbox после проверки артефактов. Значения схемы по умолчанию ограничены ACP и IN_TASK. IN_PROGRESS. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-02.2 · RECOVERY · VisualContract, bootstrap, Playground. Кнопка и карточка в studio.preview с проверкой права preview. Для выбранной ширины применяются эффективные layout и slots. Одинаковые контракты в ACP и задаче. Публичное подключение по-прежнему ограничено. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-03.1 · TS-A93 · AssetManager, StudioV1. Создание, добавление и фильтр коллекций, обратные зависимости и совместное использование файла через запрос отдельной ревизии. Физическое удаление закрыто. IN_PROGRESS, учёт ссылок на старые снимки неполный. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-03.2 · TS-A89/92/98 · Workspace, RecipeEditor, AssetManager и studio-workspace.js. Сохранение привязок AE по ролям, просмотр производных, инспектор штатной рамки с безопасной областью и границами рецепта 100/200/400%. IN_PROGRESS, проверить вручную DPR, покрытие и прозрачность. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-03.2 · TS-A88 · AssetManager и Media. Проверка очереди до приёма, размеры без увеличения и ограничение пикселей, прозрачность, повторная сверка MIME и размеров. Для одного оригинала одного автора зафиксирован первый план. Изменение параметров прежнего оригинала отклоняется. IN_PROGRESS. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-03.3 · TS-A20–26 · AssetManager, StudioV1, Catalog, Compatibility, BuildJob. Локальные разрешённые цвета проходят Resolver, CAS и аудит. Шапка сверяется с AFN при решении. Проверить две семьи на одной палитре и устаревший AFN. IN_PROGRESS до проверки матрицы. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-01.2 · RECOVERY · StudioSchema, Workspace, QueueReadiness, StudioV1, Storage и bootstrap. Структура таблиц проверяется через information_schema. Существующие таблицы не переделываются. Проверяется принадлежность MYBB_ROOT заявленному webroot. Вручную сверить установку и отказ на неполной схеме. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-04.1 · BuildJob, Compiler, ArtifactVerifier, BuildPanel, Acceptance и Publication. Хэш входов и ограничения манифеста v6, закрепления сборки до публикации. v5 доступна для проверки старых артефактов. Старый снимок перед новым допуском требуется пересобрать. Вручную сверить подмену и повтор. IN_PROGRESS. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-05.1 · Inventory, Library, Journal и StudioV1. Счётчики без персональных данных, сверка архивов по маркеру и запрет M3 при блокерах. Только отсутствующий архив можно восстановить по точному digest M1. Проверить повреждённую копию и изменившийся источник. IN_PROGRESS, восстановление после cutover остаётся отдельным условием. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-05.2 · D-03 · CatalogSchema, Catalog, StudioSchema и Migration/Library. af_atf_source_map связывает legacyKey и digest с ресурсом M3. Повтор сверяет ID, тип и хэш. При failed или несовместимой обрезке M3 возвращает ошибку. Старые завершённые M3 требуют сверки карты. IN_PROGRESS. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-05.3 · TS-A131/132 · Preferences, Catalog, Compatibility, Panel и presentation-preferences.js. Карта гостя ограничена доступными UUID в выбранной сборке. Существующие choices v2 не заменяются. При неполном соответствии исходник сохраняется. Проверить доступность после возврата семьи и вход без переноса гостевого состояния. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-06.1 · IN_PROGRESS A27–31. Runtime/Panel.php и presentation-preferences.js учитывают версии неактивных семейств при сбросе, отклоняют чужую схему и пытаются вернуть гостевые cookie при частичном отказе браузера. Проверить конфликт двух вкладок и запрет cookie. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-RECOVERY · Infrastructure/QueueReadiness.php и tasks/af_atf_operations.php. В штатном IN_TASK при выключенном worker прежняя отметка чтения сбрасывается в 0. ACP сообщает о несовпадении конфигурации. Ручной запуск ACP не подтверждает готовность. Сверить раздельные конфиги ACP и задачи, затем done и CSS. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-06.2 · IN_PROGRESS A62–63. AdvancedElementTheme advancedelementtheme.php не добавляет стихийный host на body профиля в режиме политики Studio. Проверить локальность оформления и эффекты листа. Runtime не включён. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-06.3 · IN_PROGRESS A61/135. Assets/HeaderAppearance, Build/BuildJob, Application/BuildPanel. В закрытом результате сверить размеры, стили и зоны по ID блока. Контент и видимость остаются у AFN. Унификация публичных контейнеров остаётся открытой. Проверки синтаксиса изменённых исходников и git diff --cached --check. Installed не проверено.

ATF-TS-REC-01 · 0.49.18. Схема и планировщик обновляются через жизненный цикл AF или защищённую диагностику Studio. Отдельный экран выводит причины блокировки, свежесть чтения очереди и недавние операции. Бюджеты доступны в штатных настройках MyBB в пределах серверных лимитов. [Проверка ACP и D-05/08](README.md#обновление-и-закрытая-сборка-владельцем). Ручная приёмка ожидается.

### Этап 09 · Expert Mode

| Задача | Исходники | Остаток и приёмка |
|---|---|---|
| [09.1](reports/09.1.md#expert-mode-в-acp) | Локальный редактор, отдельные AST-модули CSS, связанный с каталогом SVG и защищённые шаблоны с предпросмотром | Декларативный порядок слотов и вложенная декоративная композиция: грамматика DecorMarkup, редактор Expert, закрытый предпросмотр. D-05/D-08 для файлов и очереди на WARP. Приёмка 12.1 |
| [09.2](reports/09.2.md#управляемые-эффекты-и-приватные-исходники) | Managed Effects, приватное версионирование исходников, отзыв доверия, Safe Mode, гейт обязательных условий изоляции | Trusted Code Preview и исполняемые сборки заблокированы. Условия изоляции оцениваются явно, безопасный отказ ATF_PREVIEW_NOT_ISOLATED с причинами в ACP. Подключение проверенного origin и канала исполнения остаётся открытым по D-05/D-09. Приёмка 12.1 |
| [09.3](reports/09.3.md#общий-черновик-и-инспекция-стилей) | Валидация конфигурации черновика, CAS и общая история, расширенная диагностика вычисленных стилей и каскадные источники переопределений | Инспекция восьми свойств и предупреждение о ручном переопределении в Easy/Advanced реализованы в исходниках (d159b791, 052dd101); подтверждение отделено от потенциальных конфликтов. Исполнение остаётся в гейте 09.2 (D-09 открыт). Верхнеуровневая responsive остаётся зарезервированной; перенос новых полей относится к этапу 10. Приёмка 12.1 |

Синтаксис изменённых PHP и JS проверен чтением (PHP CLI и node недоступны в текущем окружении); git diff --check чистый. Функциональная проверка на WARP остаётся за владельцем на 12.1.

09.2 · Уточнение владельца о публичной доставке. Управляемые эффекты и штатный Visual API доступны гостям и пользователям, если включена соответствующая доставка. ACP-права проверяются при управлении, а отбор на фронтенде использует принятую сборку, семейство, компоненты страницы и политику движения. Флаги WARP сохраняются. [Аудит](reports/09.2.md#аудит-публичной-доставки)

### Открытые пункты этапа 09

| Требование | Критерий закрытия |
|---|---|
| 09.1 / TS-A73, A103 | Декларативная вложенная декоративная композиция сохраняется, проверяется по реестру и отображается в закрытой сборке. Защищённые слоты и действия сохраняются. Реализовано в исходниках (e0b839ae, 86e3ee03, ebe79829, bf279f55); закрытие после ручной приёмки 12.1. |
| 09.2 / TS-A100, A102 | Отдельный проверенный origin D-05/D-09. Реальная CSP, бескуковая граница и ограниченный канал связаны с точной ревизией и SHA-256. Включение требует отдельного решения владельца. Реализовано в исходниках (e5eea4ac, 7fee4140): явная оценка обязательных условий и безопасный отказ ATF_PREVIEW_NOT_ISOLATED; транспорт исполнения и одноразовый токен не реализованы. Закрытие после подтверждения D-05/D-09 владельцем и ручной приёмки 12.1. |
| 09.3 / TS-A74, A76 | Диагностика вычисленных стилей расширена на размерные свойства и различает подтверждённый результат и потенциальный конфликт; предупреждение о ручном переопределении видно в Easy/Advanced. Реализовано в исходниках (d159b791, 052dd101); закрытие после ручной приёмки 12.1. Верхнеуровневые адаптивные поля остаются зарезервированными до этапа 10. |

### Этап 10 · Package Engine

| Задача | Готовность исходников | Открытые работы |
|---|---|---|
| [10.1](reports/10.1.md#переносимый-контейнер-v2) | IN_PROGRESS. Контейнер v2, очередь, разрешённые Standalone-байты и точные Linked-ссылки. Сохранено чтение v1. | Полный перенос шрифтов и внешних лицензированных зависимостей, самостоятельные расширения каталога. Подписи зависят от D-09. |
| [10.2](reports/10.2.md#мастер-анализа-и-регистрации) | IN_PROGRESS. Карантин, проверка ZIP, план, подтверждение, ограниченные стратегии конфликтов, транзакция с журналом результата. | Отдельные решения для разных ревизий одного логического ресурса и восстановление неактивных конфигураций с неизвестными внешними контрактами. |
| [10.3](reports/10.3.md#обновления-восстановление-и-каталог) | IN_PROGRESS. Three-way для импортированного семейства с закреплённой цепочкой из пакета, ограниченная переносимая копия, локальный каталог и новые закрепления ресурсов. | Обновление многокорневых графов и локальных перепривязок родителей, полный перенос истории и настроек библиотеки, полный учёт прежних backup и внешних потребителей. Физическая очистка закрыта. |

На WARP требуется проверка D-05/D-08 и ручная приёмка 12.1. Активация и этап 11 остаются вне этого изменения.


### Продолжение PR #1309

- 10.1. Реализовано согласованное D-09 подписание Ed25519 v1 и локальное управление доверием. Добавлены перенос разрешённых начертаний AF_LocalFonts и контракт внешнего поставщика. Конкретный поставщик должен зарегистрировать разрешающие обработчики.
- 10.2. Разрешение конфликтов привязано к ревизии. Поддержано явное сопоставление визуальной ревизии AFN. Неизвестный необязательный контракт хранится в проверенном архиве с явной диагностикой отключённых правил.
- 10.3. Merge обрабатывает несколько корней и сохраняет локального родителя через проверенный пин. Backup поддерживает архивные и карантинные записи и хранит метаданные Legacy-библиотек и импортов. Очистка учитывает также исторические входы сборки и сохранённые конфигурации.
- Статус этапа остаётся IN_PROGRESS. Перенос Undo/Redo из сессии, защищённое применение Legacy-настроек и полный индекс старых архивов и внешних потребителей имеют отдельные критерии закрытия. PR #1309 остаётся Draft. 11.1 зависит от завершения и слияния этапа 10.

### Закрытие обязательных сценариев этапа 10

- TS-A122. Черновики, история ревизий и отдельные сохранённые контрольные точки переносятся штатным Backup. Браузерный Undo/Redo остаётся опциональным и показан в ACP как исключённый из текущего экспорта.
- Legacy-библиотеки. ACP сравнивает текущие и резервные данные. Выбор проверяется и применяется с CAS, проверкой файлов и атомарным журналированием результата.
- Провайдеры. Приостановленные правила доступны для проверки через существующий Playground и явного применения в черновик. Недоступные контракты остаются в архиве.
- Обратные ссылки. Добавлена переиндексация доступных копий, сверка Legacy-файлов и версия 1 контракта поставщика зависимостей. Оставшиеся клиенты из карты 11.1 входят в объём 11.1. Физическое удаление закрыто.
- Ручная приёмка перенесена на 12.1. Production Runtime и Trusted JS не включались.

### Подготовка приёмки 12.1 (ветка atf-ts-12-1-acceptance-prep)

- Создан единый документ [ATF_MANUAL_ACCEPTANCE_PLAN.md](ATF_MANUAL_ACCEPTANCE_PLAN.md): готовность, обязательства по категориям, предусловия и резервные копии, статические проверки, последовательность обновления, миграция/совместимость, D-05/D-08/D-09, матрицы приёмки по блокам Studio и поверхностям Coverage, интеграции, публикация/откат/восстановление, стоп-критерии, допуск Production Runtime и условия разблокировки 11.2. Каждый сценарий имеет ID, предусловия, действия, ожидаемый результат, PASS/FAIL и зависимости.
- Существующие критерии ROADMAP, TS-A145 (15) и TS-A192 (18) объединены по ссылкам и трассировочным таблицам без дублирования текстов; зафиксированы расхождения документации (§17 плана) без их исправления.
- Подготовка не является завершением 12.1: ручная приёмка не проводилась, статус BLOCKED сохранён, READY/Verified не присваивались. Новые функции не реализовывались; изменения ограничены документами приёмки.
- Первый практический шаг владельца: PRE-01 (фиксация фактов окружения WARP) и BAK-01 (полная резервная копия через FASTPANEL) по плану.
- Stage A (2026-12-21): PHP CLI и Node недоступны; в приложении A отчёта 12.1 зафиксирован точный реестр непроверенных файлов после диапазона f5195824 (83 собственных PHP, 55 vendor PHP, 7 JS аддона; 17 PHP и 2 JS интеграционных) и команды владельца. Исходники не изменялись. Stage B: независимых обязательных остатков без владельца/D-09 не выявлено.

### Сверка PR #1310 (ветка atf-ts-11-1-pr1310-reconciliation)

- Адресное сравнение d3a9b159 против origin/main 32f204a3 без слияния и перебазирования. Таблица классификации — в [отчёте 11.1](reports/11.1.md#сверка-pr-1310-с-актуальным-main).
- Перенесено только уточнение PortableProvider::dependencies() (f07bb6bf): отключённый владелец с зарегистрированным читателем и ресурс header без подключённого читателя fastnews дают provider_unknown; неполные ответы блокируют очистку. Контракт v1 и ключи результата не изменены.
- Дефект PR (af_atf_surface_html() объявлена внутри af_atf_surface_attributes()) не переносился. Остальные изменения PR признаны реализованными новыми контрактами main либо связанными с архитектурой PR; перенос целиком не выполнялся. Гейты, права, Legacy и Production Runtime не затрагивались. PHP CLI недоступен; проверка чтением и git diff --check.

### ATF-TS-RECOVERY-UI — восстановление интерфейса Studio (ветка atf-ts-recovery-ui)

- Основание: повторная ручная приёмка интерфейса отклонена владельцем (FAIL). Задача RECOVERY-UI-01…11 выполнена последовательно от базы 32f204a3, каждая подзадача отдельным коммитом: UI-01 f75bcf83 (работоспособность), UI-02 03051de1 (архитектура рабочей области), UI-03 269c5a2e (Easy), UI-04 77b5f8a9 (Advanced), UI-05 d9bc0a92 (Expert), UI-06 fa477e88 (Playground), UI-07 f6bbdf81 (библиотека ресурсов), UI-08 d0635384 (миграция и создание семейства), UI-09 cf78f842 (ревизии/публикация/пакеты/бэкапы), UI-10 4c2560a6 (диагностика/локализация/состояния), UI-11 (соответствие эталону и подготовка приёмки).
- Серверные контракты, гейты, CSRF/CAS/SHA-256, изоляция предпросмотра, миграционные операции и Legacy не изменялись. Изменены studio-workspace.js/css, Workspace.php, BuildPanel.php, manifest.php.
- Единый отчёт: [reports/RECOVERY-UI.md](reports/RECOVERY-UI.md) — проверочный лист по UI-спеке §1–8, обход условий отказа §16, сценарии повторной приёмки RUI-01…RUI-13.
- Визуальная проверка в браузере не выполнялась (среда недоступна); визуальное соответствие эталону не заявляется. Симптом нестилизов Playground по коду не воспроизводится — ключевая ручная проверка RUI-06. D-05/D-08/D-09 открыты; Production Runtime и Trusted JS не включались. Статус: ожидает повторной ручной приёмки владельца.
### ATF-TS-FIX-01 · Целостность ответов Studio (ветка atf-ts-fix-response-integrity)

- Исправлена передача JSON через оболочку ACP. Все AJAX-операции Studio читают один формат Base64/UTF-8, а обычная страница экранирует JSON с сохранением HTML-ссылок на символы.
- Добавлены диагностика транспорта и отказов Studio, а также подтверждение вставки фрагмента в iframe. Связанные условия для черновика, режимов и визуальных ресурсов разобраны по исходникам.
- [Отчёт и сценарии FIX-01…FIX-05](reports/RECOVERY-UI.md#7-atf-ts-fix-01--целостность-ответов-studio). Слой установки WARP, вставляющий пробелы, остаётся предметом ручной проверки. Предыдущая приёмка REJECTED BY OWNER, повторная ожидается. D-05/D-08/D-09 остаются открытыми.

### ATF-TS-RECOVERY-02 · A/B — карта механизмов и каталог

- Сопоставлены реестр зон, выделение, scoped CSS, обновление предпросмотра и сохранение AdvancedAppearance с действующими точками расширения ATF. Реализация использует существующие контракты редактора.
- Studio открывается каталогом системных и пользовательских семейств. Создание из ATF Base и копирование ревизии используют действующие операции Studio. Редактор, библиотека и управление открываются отдельно.
- [Карта, реализация и сценарии REC02-B1…B5](reports/RECOVERY-UI.md#8-atf-ts-recovery-02--каталог-семейств-и-карта-advancedappearance). Приёмка REJECTED_BY_OWNER, повторная ручная проверка B ожидается. Этапы C–F и D-05/D-08/D-09 остаются открытыми.

### ATF-TS-RECOVERY-02 · C–F — рабочая область и визуальное редактирование

- C `1e20a5a1`: Grid по доступной ширине ACP, общие команды сохранения и истории, разделение инструментов и причины блокировок.
- D `f3168a37`: выбор нативной карточки главной через VisualContract, контекстное изменение цвета, рамки, геометрии и общая история черновика.
- E `92d73628`: отдельные входы страниц и Playground, виртуальные 1440/834/390 px и прежний транспорт Studio.
- F `1905f255`: упрощённые глобальные настройки, каталог ресурсов и карточки диагностики. [Отчёт и развёртывание](reports/RECOVERY-UI.md#9-atf-ts-recovery-02cf--workspace-интерактивное-редактирование-и-приёмка) · [Матрица ручной проверки](ATF_MANUAL_ACCEPTANCE_PLAN.md#101-повторная-приёмка-rec02-cf-на-warp).
- PARTIAL / OWNER_ACCEPTANCE_PENDING. Интерактивное нативное покрытие пока ограничено карточкой главной, кандидаты нескольких несохранённых правил в одном предпросмотре не объединяются. Визуальная проверка на WARP и D-05/D-08/D-09 остаются открытыми.

### ATF-TS-RECOVERY-03–04 · Выбор нативных зон и совокупный предпросмотр

- RECOVERY-03 `bce4367b`: выбор по VisualContract и экземпляру, дерево текущей страницы с вложенностью, контекстные свойства шести нативных презентаций. Защищённые зоны с безопасным представлением доступны для осмотра.
- RECOVERY-04 `221b2b7a`: применение всех допустимых ожидающих правок к одной версии черновика в памяти. Обновление в изолированном iframe подтверждается по существующему каналу. Сохранение остаётся последовательностью операций с CAS.
- **PARTIAL / OWNER_ACCEPTANCE_PENDING.** Результаты поиска, отдельные слои AdvancedAppearance, KnowledgeBase и игровые области без безопасного представления не получили интерактивного редактирования. Статические проверки не подтверждают внешний вид и сценарии WARP. D-05/D-08/D-09 открыты.
- [Отчёт, матрица и файлы развёртывания](reports/RECOVERY-UI.md#10-atf-ts-recovery-0304--интерактивное-покрытие-и-совокупный-live-preview) · [Сценарии владельца](ATF_MANUAL_ACCEPTANCE_PLAN.md#20-повторная-приёмка-rec-03-и-rec-04-на-warp).

### ATF-TS-RECOVERY-05 · Повторная приёмка WARP

22.12.2026 · **PARTIAL / OWNER_ACCEPTANCE_FAILED**. Основание — ручная приёмка владельца и предоставленные сценарии отказа.

### ATF-TS-RECOVERY-06 · Восстановление сценариев и D10

- Базовая ревизия `bd3bfc18`. Коммиты A–F: `adc36205`, `980656d4`, `40f90033`, `a282da85`, `a0213de0`, `4e5ee4ca`. Уточнение маршрута загрузок и компоновки `e5b7910a`, сохранение системы оформления в закрытой сборке `fb4e5353`.
- ATF-TS-D10 применяется при штатной установке и обновлении. Закрытое хранилище БД и регистрация задачи MyBB подготавливаются из существующего жизненного цикла AF. Ручной запуск проверки и восстановление доступны через ACP.
- Статус **PARTIAL / OWNER_ACCEPTANCE_FAILED** сохраняется до повторной ручной приёмки WARP. Проверки исходников завершены. Установленные в WARP маршруты, поведение БД и внешний вид требуют владельческой проверки.
- [Матрица замечаний и поставка](reports/RECOVERY-UI.md#atf-ts-recovery-06) · [План WARP](ATF_MANUAL_ACCEPTANCE_PLAN.md#21-повторная-приёмка-recovery-06-и-d10-на-warp).

### ATF-TS-RECOVERY-07 · Preview, Workspace и общие пресеты

- Исходная ревизия `e6b52b2e5c7c106d4f875dd66b74c6c82fc578fa`. Preview подготавливает включённых владельцев перед HTML/AJAX и открывает страницы форума независимо от каталога Playground. Выбор постбита работает через контракт внешней обёртки. Workspace получил режимы масштаба и открывает инструменты выбранного режима.
- Studio использует карточки и редактор исходных пресетов. Изменение исходного пресета из Studio добавляет ревизию к существующему ресурсу. Совместимость и переопределения по-прежнему относятся к точной ревизии. Черновик можно переключить на проверенный пресет и сохранить его отдельно от прочих ресурсов.
- **Реализация проверена локально в указанном объёме / OWNER_ACCEPTANCE_PENDING.** Не подтверждены окружение WARP, полный набор интегрированных аддонов и внешняя приёмка на существующих данных. [Отчёт и поставка](reports/RECOVERY-UI.md#atf-ts-recovery-07) · [Повторная приёмка](ATF_MANUAL_ACCEPTANCE_PLAN.md#22-повторная-приёмка-recovery-07-на-warp).

### ATF-TS-RECOVERY-08 · Редакторы, библиотека и публикация

- Повторная приёмка RECOVERY-07 на WARP 22.12.2026, по результатам владельца, частично подтвердила работоспособность Preview и выявила блокирующие дефекты геометрии, редакторов и публикации. Записи прежних проверок сохранены.
- База `bbdd434b3671eb6dda6360b7baf0e73cedeeb5b2`. RECOVERY-08 добавляет общую геометрию Preview, интерактивный масштаб, устойчивость инспектора, единый ряд категорий, возврат обработанной загрузки в редактор, рабочие входы в рамки, эффекты и оформление форумов, а также диагностику публикации.
- **Частичная реализация. Приёмка RECOVERY-08 владельцем ожидается.** Публикация при штатном закрытом хранилище D10, отдельное управление доступностью опубликованных семейств и индивидуальные переопределения форумов требуют дальнейшей работы. [Отчёт](reports/RECOVERY-UI.md#atf-ts-recovery-08) · [Сценарии WARP](ATF_MANUAL_ACCEPTANCE_PLAN.md#23-повторная-приёмка-recovery-08-на-warp).


### ATF-TS-COMPLETE-00 · Сверка main и утверждённой спецификации

**Статус COMPLETE-00 — выполнено. Статус итоговой приёмки Studio Completion — OWNER_ACCEPTANCE_PENDING.** Сверка по main `454aae5d9be25b61280c38c6e8342a8fb2ae485b`, PR #1332, хвост RECOVERY-08 `599dd87a`…`41325ed5`. Установка WARP и фактический статус её production-компонентов в этой задаче не проверялись. Источники — [Master](ATF_THEME_STUDIO_MASTER_SPEC.md), [Architecture](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md), [UI](ATF_STUDIO_UI_SPECIFICATION.md), [Release Gates](ATF_IMPLEMENTATION_ROADMAP.md#4-release-gates--18-обязательных-критериев-ts-a192), [RECOVERY-08](reports/RECOVERY-UI.md#atf-ts-recovery-08).

#### Сопоставление требований с действующими путями

Пути компонентов в таблице относятся к `inc/plugins/advancedfunctionality/addons/adaptivethemeframework/src/`. В каждой строке отделены сведения о действующем пути и критерии, которым ещё нужны реализация или доказательства. Матрица roadmap §3 связывает каждый из 192 ID с первичной задачей. План §5 связывает исторические задачи с действующей очередью.

| Блок Master | Путь на проверенной базе | Пробел или ограничение доказательств | COMPLETE |
|---|---|---|---|
| A · A01–A13 | `FamilyCatalog`, `FamilyStore`, `Inheritance`, `Tokens/Resolver`: срез семейства, создание, режимы clone/inherit, проверка схемы при записи. | Полный цикл семейства и опубликованная доставка всех результатов требуют ACP/Runtime-проверки. Входы, наследование, защищённые системные семейства и CAS должны пережить миграцию. | 02–03, 06, 14 |
| B · A14–A16 | `Families/VisualPolicy`, `PolicyEditor`; контракты AdvancedAppearance и AET сохраняют владение личными данными и стихиями. | Сквозные Adaptive/Personal, viewer opt-out и scope стихии для профиля/постбита/листа требуют проверки на реальных владельцах. | 10, 14 |
| C · A17–A19 | `Storage`, `Operations`, `Compiler`, `Publication`, `Acceptance`; локальная проверка выявила архивный SQL-отказ и запрет публичной промоции в режиме БД. | Штатная физическая часть D11, полный цикл публикации/отката и устойчивость после частичного завершения. | 01–02 |
| D · A20–A26 | `Assets/Catalog`, `Compatibility` и существующий AF Config Store; регрессия проверила fallback с сохранением исходного значения. | Единый визуальный выбор применимых ревизий, назначения по семейству и роли, соблюдение серверного ограничения на всех входах. | 03–06, 10 |
| E · A27–A31 | `Runtime/Panel` строит модель по активным проверенным публикациям, `Appearance` выбирает эффективное значение. | Отдельная доступность семьи, управление Runtime из ACP, полный цикл гостя/аккаунта и сохранность предыдущих предпочтений. | 02–03, 14 |
| F · A32–A42 | `Components/VisualContract`, `Layout`, `ComponentCoverage`, `Runtime/VisualAssets`; тест прошёл регистрацию владельца и CSS постбита. | Библиотека элементов, покрытие общих контрактов и игровых поверхностей, фактический AJAX lifecycle и условная доставка. | 06, 09, 11, 14 |
| G · A43–A52 | `Workspace`, `Playground`, `ForumPreview`, `RecipeEditor`; проверено открытие изолированного Preview. | Визуальные контролы для всех обычных сценариев. Геометрия и части рамок в Advanced всё ещё имеют JSON-поля. Требуются сохранение материала, рецепта и проверка поведения Workspace в ACP. | 07–08, 11 |
| H · A53–A64 | `ComponentEditor`, `PolicyEditor`, токены и управляемые эффекты в существующем Visual API. | Структура, состояния, инспекция, полный визуальный lifecycle эффекта, редакторы политик и переопределения категории/форума. | 06, 09–11 |
| I · A65–A77 | `Expert`, `CssModules`, `DecorMarkup`, `ScriptTrust`; безопасный код можно просматривать отдельно от доверенного. | Полный цикл безопасного Expert и диагностики конфликтов. Исполнение Trusted JS требует отдельной проверки изоляции и разрешения D-09. | 05, 12 |
| J · A78–A93 | `AssetManager`, `Media`, `SvgInspector`, `EditorFonts`; RECOVERY-08 связывает форму загрузки с экраном ресурса. | Физический файловый менеджер, роли SVG, повторяемый цикл каждой загрузки/ревизии, usage и безопасная очистка с учётом всех потребителей. | 01, 04–08 |
| K · A94–A108 | `StudioV1`, `QueueReadiness`, `Storage`, `Runtime/Safety`: регрессия подтверждает отказ Preview без CSRF, Chromium подтверждает управляемый CSP-кадр. | Полная матрица прав, изоляция D11, реальная задача, бюджеты, отказ и восстановление, Safe Mode. | 01–02, 04–05, 12, 15 |
| L · A109–A123 | `PackagePanel`, `PackageJobs`, `ArchiveV2`, `PackageImport`, `Backup` и прежние отчёты 10.1–10.3. | ZIP на штатном хранилище, разрешённые провайдеры и лицензии, сопоставление форумов, точные Linked-зависимости и полный импорт/backup/restore. | 01, 10, 13 |
| M · A124–A146 | `Migration/Inventory`, `SystemSeeds`, `Preferences`, `ConfigurationRollback`; адаптеры и историческая матрица 11.1. | Повторяемый dry run/cutover, все шесть семейств, 15 условий TS-A145, интеграции и решения по Legacy-исключениям. | 03, 13–16 |
| N · A147–A192 | `Infrastructure/StudioSchema`, `Contracts/RuntimeV1`, компиляция, Runtime и диагностика ATF через AF/MyBB. | Собирать доказательства для всех 18 Release Gates, измерить целевые среды, завершить owner acceptance. | 01–16 |

#### Дефекты и незакрытые сценарии RECOVERY-08

| ID / важность | Компонент и основание | Последствие и закрытие | Уверенность |
|---|---|---|---|
| SC00-01 · блокирует штатный архив | `Infrastructure/Storage.php`, `archive()`. MySQL 8.0.46 отклоняет SQL `SELECT 1 AS stored` с зарезервированным `stored`. | После INSERT остаются строка staging и строка по digest, операция сообщает `atf.storage_database_io`. В 01 исправить SQL и проверить обычный архив, отказ, повтор, очистку и чтение бинарного объекта на MySQL 8.0. | Подтверждено интеграционно |
| SC00-02 · блокирует штатный выпуск | `Build/Publication.php`, `switchBuild()`, и `Infrastructure/Storage.php`, `promote()`. Явные гейты развёртывания и отказ `atf.storage_file_feature` в режиме БД. | D11 и гейты реализации в 01–02. Принятая закрытая сборка не может стать штатной публичной сборкой в этой базе. | Подтверждено кодом, регрессией и проверкой CSS-промоции на MySQL |
| SC00-03 · блокирует управление пользовательским выбором | `Runtime/Panel.php`, `model()`: выбор формируется по актуальному поколению публикаций. | В 02–03 добавить отдельное состояние доступности и ACP-управление Runtime, проверить скрытый опубликованный build, fallback и восстановление выбора. | Подтверждено кодом |
| SC00-04 · неполный визуальный цикл | `RecipeEditor.php`, `render()` использует JSON в полях geometry/pieces режима Advanced. `PolicyEditor.php`, `render()` открывает контракты типов без завершённых индивидуальных назначений из 08.7. | В 07–08 заменить поля визуальными контролами. В 10 хранить локальные назначения отдельно от переносимых, в 13 использовать явное сопоставление при импорте. | Подтверждено кодом и отчётом |
| SC00-05 · пробел проверки | `Playground.php`, `ForumPreview.php` и `assets/studio-workspace.js`. 08.1/08.2 частично подтверждены, включая ширины тестового кадра. Полный нативный picker, фокус в реальном ACP и все комбинации страниц/аддонов не проверены повторно. | В 11 прогнать REC08-01–03 с живым Workspace, интеграции и отсутствующих провайдеров — в 14. | Ограничение доказательств |
| SC00-06 · пробел UI и проверки | `AssetManager.php`, `uploadForm()`, `resourceEditor()`, `mediaPreview()`. Есть переход после загрузки и безопасный preview. Штатные фоновые циклы, роли SVG, назначение типов и Legacy-входы не подтверждены в полном объёме. | В 03–05 завершить сценарии 08.3/08.4 и REC08-04/05, включая запись ревизии и возврат в семейство. | Подтверждено для границ реализации, полный цикл ожидает проверки |
| SC00-07 · пробел проверки | `PolicyEditor.php` и `assets/studio-visual.js`. RECOVERY-08 добавил состояние воспроизведения и выбор нативной цели. | В 09 проверить фактический запуск, reduced motion, переход страницы, очистку и сохранённый результат по REC08-07. | Ограничение доказательств |

#### Фактически выполненные проверки

- PHP 8.4.28 с DOM и mbstring: `tests/atf-studio-recovery-07.php` прошёл. Проверены регистрация владельца, закрытый HTML/AJAX Preview и Base64, условия доступности сценария, postbit CSS, защитный отказ без CSRF, fallback пресета и гейты D10. Запуск без DOM не являлся рабочей конфигурацией теста.
- Чистая MySQL 8.0.46 с драйвером MyBB 1.8.41: две попытки штатной установки StudioSchema/Storage и проверка записи/чтения probe прошли. Воспроизведён SC00-01, проверено частичное состояние и чтение закрытой записи после ошибки. Отдельная проверка подтверждает штатный запрет `publishCss()` в DB-режиме на этой базе. Фикстура использовала изолированную БД, без полного запущенного MyBB или Task Manager.
- Headless Chromium 156: документ реального PHP Preview из Base64 получен из существующей фикстуры. Проверены sandbox/CSP, `document-ready` от непрозрачного origin, карточка форума и ширины 1440/834/390/320 CSS px. Использован штатный помощник привязки origin. Этот прогон покрывает документ Preview, а сквозное редактирование в ACP остаётся в 11.
- Проверки документации: `git diff --check`, сохранность 192 строк матрицы, покрытие исторических задач, последовательность COMPLETE-00–16, зависимости и связность 18 Release Gates.

Изменённые документы в `docs/ATFThemeStudio/`: `README.md`, `ATF_THEME_STUDIO_MASTER_SPEC.md`, `ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md`, `ATF_STUDIO_UI_SPECIFICATION.md`, `ATF_SECURITY_ARCHITECTURE.md`, `ATF_ASSET_PACKAGE_SPECIFICATION.md`, `ATF_IMPLEMENTATION_ROADMAP.md`, `ATF_MANUAL_ACCEPTANCE_PLAN.md` и этот журнал. Коммит задачи идентифицируется сообщением `ATF-TS-COMPLETE-00 Synchronize Studio completion roadmap`.

Следующая задача COMPLETE-01 зависит от D11 и базы AF/MyBB: проверить реально настроенный uploads и безопасное файловое назначение, writer/ограничения MySQL, закрытое временное размещение и запуск общей задачи с PHP 8.1. SC00-01 входит в критерии COMPLETE-01. Доступ к WARP не является зависимостью начала задачи.

### ATF-TS-COMPLETE-01 · Файловое хранилище ресурсов и ACP File Manager

База `e5b7ce7a` (COMPLETE-00, PR #1333). Поставка ATF 0.49.27. Выделенная область настроенного MyBB uploads создаётся при записи из ACP. Файловый менеджер в Библиотеке обрабатывает физические папки отдельно от виртуальных коллекций. Групповая загрузка использует существующие карантин и Media queue. Управляемый просмотр выдаёт проверенный результат через ACP. Catalog присваивает стабильный ресурс и связывает новую ревизию с физической копией в одной транзакции. Замена, копирование, перенос и очистка сохраняют неизменяемые зависимости и не изменяют данные Gallery или AF_LocalFonts. Прежний явно настроенный файловый режим сохраняет старые маршруты.

Файлы от корня ATF: `adaptivethemeframework.php`, `admin.php`, `manifest.php`, `src/Application/{FileManager,StudioV1,Workspace}.php`, `src/Assets/{Catalog,ManagedFiles}.php`, `src/Infrastructure/{Storage,StudioSchema}.php`. Документы: README, Technical Architecture, Studio Roadmap, этот журнал и интеграции аддона. Коммит идентифицируется сообщением `ATF-TS-COMPLETE-01 Add D11 resource file manager`.

Проверки:

- PHP 8.4.28, MySQL 8.0.46, драйвер MyBB 1.8.41, Chromium 156. Изолированный ACP-контекст с реальными dispatch, формой, multipart, QueueReadiness, Operations и Media. Пройдены вложенные папки, несколько SVG и PNG, отказ для неверного MIME, права MyBB и CSRF в фикстуре, русская и английская версии, проверенная производная, повторное принятие, новая ревизия, восстановление после потери файла, поиск связанного ресурса, переименование, перемещение, отдельная копия и удаление.
- В том же контуре подтверждён отказ при наличии ссылки на ресурс, при замене папки символической ссылкой и при недоступной подготовленной области uploads. Очистка удалила просроченную незарегистрированную копию, сохранив постороннее имя. Физическое хранение не содержит открытого SVG. При имитации короткой записи через POSIX-лимит размера файла Storage вернул ошибку и убрал неполный файл.
- На исходной схеме RECOVERY-08 выполнено аддитивное обновление и повторное применение схемы. Закрытый бинарный объект и существующая коллекция сохранились. SQL-отказ SC00-01 исправлен и проверен архивированием и чтением на MySQL 8.0.46. Пройдены RECOVERY-07/08, адресный PHP lint и `git diff --check`.

Ограничения проверок: реальный MyBB ACP, планировщик WARP, PHP 8.1/8.5 и цепочка nginx + Apache требуют итоговой проверки. Контур использует штатное расширение OpenSSL для защищённых файлов на диске. Штатное публичное переключение Runtime и разрешение публичной выдачи по хешу принятой сборки остаются в COMPLETE-02. Следующая задача использует закрытый журнал, существующие ACL/CAS и физическую поставку D11, сохраняя опубликованные ревизии. Статус итоговой приёмки — OWNER_ACCEPTANCE_PENDING.

### ATF-TS-COMPLETE-02 · Публикация, Production Runtime и откат

База `8456502d` (COMPLETE-01, PR #1334). Поставка ATF 0.49.28. В ACP проверка черновика, постановка в очередь, предпросмотр артефакта и подтверждение принятого хеша ведут к атомарному переключению существующего журнала публикаций. Отдельные действия меняют доступность семейства и Production Runtime. Прежние проверенные артефакты сохраняются для отката. D11 выдаёт только подготовленные CSS и производные принятой публикации по адресам с контрольной суммой. При недоступности физической копии возвращаются те же байты из закрытого Storage. Фоновая очистка убирает оставшиеся после прерванных промоций устаревшие незарегистрированные копии. Выдача и сборка Trusted JavaScript остаются отдельной возможностью с прежними ограничениями.

Файлы ATF: `adaptivethemeframework.php`, `admin.php`, `forum-style.php`, `header-settings.php`, `header-zones.php`, `index-surface.php`, `manifest.php`, `src/Application/{BuildPanel,StudioV1,Workspace}.php`, `src/Build/{ArtifactVerifier,BuildJob,Compiler,Publication}.php`, `src/Components/VisualContract.php`, `src/Contracts/RuntimeV1.php`, `src/Infrastructure/{FamilyStore,Operations,StudioSchema}.php`, `src/Runtime/{Activation,Panel,PublicAssets,VisualAssets}.php`, `src/Tokens/Styles.php`, `tasks/af_atf_operations.php`. Обновлены адресная проверка `tests/atf-studio-recovery-07.php`, Technical Architecture, README, интеграции аддона и этот журнал. Коммит идентифицируется сообщением `ATF-TS-COMPLETE-02 Publish verified Studio builds through D11`.

Проверки:

- Реальная локальная установка MyBB 1.8.41, MySQL 8.0.46, PHP 8.4.28, Chromium 156, штатные ACP и MyBB task.php. AF, ATF, FastNews и AdvancedMenu включены через ACP. Черновик, PNG, техническая и художественная совместимость, сборка, просмотр и подтверждение созданы по действующим маршрутам. Проверены отказ до принятия, первая публикация скрытого семейства, включение Runtime, явная доступность и сокрытие, вычисленный токен цвета на публичной странице, контрольная сумма, HTTP 304, HEAD и отказ POST, медиа, отключение и повторное включение Runtime на странице списка тем, повтор того же запроса, вторая публикация, переход на предыдущую сборку при недоступности текущего CSS, откат и повторная активация.
- В том же MyBB проверены настоящая ошибка сборки при отзыве зависимости, кнопка повтора, возобновление операции с истёкшей арендой, отказ вставки в журнал публикаций, сохранение прошлого указателя и отсутствие публичного URL у несостоявшейся публикации. После снятия тестового ограничения опубликованы те же входы. Проверена побайтовая идентичность выдачи при недоступной физической копии. Очистка сохранила зарегистрированную производную.
- Два одновременных HTTP-запроса с отдельными MySQL-соединениями предъявили одинаковое ожидаемое поколение и разные принятые сборки. Зафиксировано одно переключение, проигравшая операция получила 409.
- Прошли RECOVERY-07/08, синтаксические проверки изменённых PHP и `git diff --check`.

Приёмка владельцем WARP, nginx + Apache и целевых SAPI PHP 8.1/8.5 ожидается. Устаревшие опубликованные файлы сохраняются, пока их снимки доступны для отката. В COMPLETE-03 проверить жизненный цикл сохранённых семейных предпочтений и зависимый выбор во всех пользовательских точках входа. Общий статус студии — OWNER_ACCEPTANCE_PENDING.

### ATF-TS-COMPLETE-03 · Семейства, миграция и управление версиями

База `1401c91f` (COMPLETE-02, PR #1335). Поставка ATF 0.49.29. Для Готики, Гримдарка, Фэнтези, Киберпанка, Космоса и Минимализма миграция сохраняет исходный снимок и открывает отдельный редактируемый черновик. Сборка проверяет комплектные стили и SVG, применяет изменения Studio поверх исходного профиля и проходит обычные предпросмотр, подтверждение и публикацию. Повтор миграции сохраняет уже открытые черновики. Для восстановления доступны возврат к предыдущей проверенной публикации и отключение Production Runtime с переходом на Legacy.

Каталог показывает реальный предпросмотр в изолированном кадре, публикацию, доступность и изменения черновика. Отдельная история показывает сравнение с выбранной ревизией, восстановление в текущий черновик и откат к ранее принятой публикации. Пользовательские семейства можно создать, скопировать или унаследовать от снимка. Архив снимает доступность. Удаление сохраняет версии и журнал как историю и блокируется при наличии зависимого семейства. Назначение семейства по умолчанию использует аддитивное поле `default_family_id` и сохраняет приоритет выбора пользователя.

Файлы ATF: `adaptivethemeframework.php`, `visual-families.php`, `manifest.php`, `assets/studio-workspace.css`, `src/Application/{FamilyCatalog,Playground,StudioV1,Workspace}.php`, `src/Build/{Acceptance,ArtifactVerifier,BuildJob,Compiler,Publication}.php`, `src/Families/{Family,SystemProfile}.php`, `src/Infrastructure/{FamilyStore,StudioSchema}.php`, `src/Migration/SystemSeeds.php`, `src/Runtime/{Activation,Appearance,Panel}.php`. Обновлены этот журнал, roadmap, план миграции и README. Коммит идентифицируется сообщением `ATF-TS-COMPLETE-03 Manage system families and version history`.

Проверки:

- На MyBB 1.8.41, MySQL 8.0.46, PHP 8.4.28 и Chromium 156 выполнены штатные миграция M1–M4, очередь MyBB, подтверждение и публикация всех шести семейств. Повтор M2 переиспользовал шесть исходных снимков. Сохранились контрольная сумма существующего черновика и выбор Готики в профиле пользователя.
- На публичном MyBB для каждого из шести семейств сверены профиль, адреса стилей, вычисленные CSS-токены и фактически загруженные SVG-рамки до и после переключения Runtime. После правки Готики изменился вычисленный цвет. Восстановление в черновик и откат публикации сработали, контрольная сумма исходной ревизии сохранилась.
- Через ACP проверены карточки с изолированными превью и отдельной историей, создание черновика с нуля, копирование, наследование и публикация нового семейства, назначение по умолчанию, снятие доступности, архивация, восстановление из архива и удаление с сохранением журнала. Прошли RECOVERY-07/08, синтаксические проверки изменённых PHP и `git diff --check`.

Перед переходом на WARP остаются общая проверка Legacy-вариантов и всех точек входа предпочтений в COMPLETE-14, проверка nginx + Apache и целевых SAPI PHP 8.1/8.5. Миграция и включение выполняются через ACP после проверки. Следующая задача COMPLETE-04 использует стабильные ID семейств и отдельные проверенные назначения ресурсов из COMPLETE-01/03. Приёмка владельцем — OWNER_ACCEPTANCE_PENDING.

### ATF-TS-COMPLETE-04 · Семейства, зависимые ресурсы и пользовательское оформление

База `53406a2a` (COMPLETE-03, PR #1336). Поставка ATF 0.49.30. В редакторе семейства доступны назначения точных ревизий пресетов, фонов и шапки, значения по умолчанию, визуальные карточки, порядок, исключение и переход к ресурсу. Обратные назначения открываются из редакторов пресетов и фонов. Одну и ту же ревизию можно разрешить в нескольких семействах. Художественная совместимость и разрешение выбора сохраняются отдельно. Компилятор 13 закрепляет список и порядок в проверенной сборке. Runtime применяет текущие запреты поверх этого списка и сохраняет прежний пользовательский выбор для возможного возврата. Добавление нового варианта и изменение порядка требуют публикации. Исключение и архивирование действуют на следующем запросе.

AdvancedMenu показывает семейство перед пресетом, фоном и остальными применимыми настройками. Варианты меняются вместе с семейством. Гости сохраняют выбор через серверную проверку и cookie. У пользователей с аккаунтом применяются серверные предпочтения семейства. Недоступный вариант получает действующее значение по умолчанию или базовое оформление семейства. Критические зависимости по-прежнему проверяются целиком. Исправлены локализованная строка выбранного семейства и адрес загрузки производной фона в CSS на публичном форуме.

Файлы ATF: `adaptivethemeframework.php`, `admin.php`, `admin-backgrounds.php`, `admin-presets.php`, `forum-style.php`, `manifest.php`, `assets/{background-layer.css,presentation-preferences.js}`, `src/Application/{AssetManager,StudioV1,Workspace}.php`, `src/Assets/{Catalog,CatalogSchema,Compatibility}.php`, `src/Build/{ArtifactVerifier,BuildJob,Compiler}.php`, `src/Families/Family.php`, `src/Infrastructure/{FamilyStore,StudioSchema}.php`, `src/Runtime/{Appearance,Panel}.php`. AdvancedMenu: `advancedmenu.php`. Обновлены текущий журнал, roadmap, Technical Architecture и README. Коммит идентифицируется сообщением `ATF-TS-COMPLETE-04 Publish family resource choices`.

Проверено на MyBB 1.8.41, MySQL 8.0.46, PHP 8.4.28 и Chromium. Через штатные ACP, очередь, подтверждение и публикацию собраны Готика и Фэнтези с разными фонами, общим пресетом и отдельными пресетами. Проверены порядок в AdvancedMenu, запрет несовместимого или скрытого ресурса на сервере, переключение, сохранение предпочтений гостя и аккаунта, повторный вход, сброс, конкурирующее редактирование, отключение и повторное включение семейства, исключение и архивирование назначенной ревизии. Браузер загрузил проверенную производную фона из публичной сборки. Два запуска инициализации ACP восстановили аддитивное поле порядка на схеме до обновления и сохранили совместимость, разрешения и версии записей. Проверены приватное кеширование страницы с `Vary: Cookie` и неизменяемый CSS с ETag и HTTP 304. Прошли RECOVERY-07/08, адресные проверки PHP и JavaScript, `git diff --check`.

Следующая задача использует существующие паспорт, ревизию и проверки совместимости Asset Library. Проверка целевых PHP 8.1/8.5, nginx + Apache и WARP остаётся в итоговом цикле. Приёмка владельцем — OWNER_ACCEPTANCE_PENDING.

### ATF-TS-COMPLETE-05 · Единая Asset Library

База `64f34ac7` (COMPLETE-04, PR #1337). Поставка ATF 0.49.31. Единая навигация охватывает 19 типов реестра. Результаты показаны в компактных карточках или таблице, поиск и фильтры находятся рядом с выбором представления и сортировки. При сортировке по названию учитывается отображаемое имя. Медиа используют проверенные производные D11. Шрифтовый образец использует проверенную ссылку AF_LocalFonts. Пресеты и фоны показывают исходную запись только при отсутствии связи с ревизией Catalog. Для зарегистрированной ревизии сохранён переход к владельцу исходной записи.

Контекстный выбор открывает каталог с допустимыми точными ревизиями и возвращает выбор в открытую форму семейства или компонента. Сохранение и проверки остаются в исходном редакторе. Возврат к списку сохраняет фильтры. Связанные физические файлы открываются в существующем File Manager. Управление коллекциями, тегами, ревизиями, использованием и совместимостью остаётся в Catalog. Архивация пользовательского ресурса обратима. Удаление из выдачи требует предварительной архивации, закрывается при обнаружении использования и сохраняет данные для истории. CSS и Trusted JavaScript доступны в установленных экспертных сценариях с прежними правами.

Файлы ATF: `adaptivethemeframework.php`, `admin.php`, `manifest.php`, `assets/studio-workspace.{css,js}`, `src/Application/{AssetManager,FileManager,RecipeEditor,StudioV1,Workspace}.php`, `src/Assets/Catalog.php`. Обновлены журнал, roadmap, Asset Package Specification и README. Коммит идентифицируется сообщением `ATF-TS-COMPLETE-05 Unify the asset library`.

Проверки выполнялись на MyBB 1.8.41 с MySQL 8.0.46, PHP 8.4.28 и Chromium 156. Через штатный ACP и очередь проверены создание, обновление, назначение совместимости, поиск и повторное открытие 17 редактируемых типов. CSS и JavaScript используют отдельные контролируемые входы. В Chromium проверены категории, карты, таблица, проверенная миниатюра, AF_LocalFonts и выбор из редакторов семейства и компонента. Проверены копирование, архивирование, восстановление и отказ удаления используемого ресурса. Отдельно подтверждены отсутствие дубля после привязки исходного пресета, фильтр коллекции и тегов и переход из D11 File Manager в каталог и обратно. Прошли RECOVERY-07/08, PHP lint, проверка JavaScript и `git diff --check`.

Следующая задача использует единую навигацию, Media/SvgInspector, существующие паспорта и точные ревизии. Специализированный SVG Studio остаётся в очереди. Физическая очистка общих производных сохраняет прежние проверки зависимостей и хранения. Проверка WARP и целевого стека остаётся для итоговой приёмки. Статус — OWNER_ACCEPTANCE_PENDING.

### ATF-TS-COMPLETE-06 · SVG Studio и библиотека декоративных элементов

База `997a1332` (COMPLETE-05, PR #1338). Поставка ATF 0.49.32. SVG Studio поддерживает загрузку файла, вставку исходника по правам ACP, проверку штатным санитайзером и сохранение отдельной проверенной ревизии. Редактор показывает удалённые метаданные или причину отказа. Опасные конструкции, внешние ссылки и повторяющиеся ID блокируют сохранение производной. Политика v5 сохраняет чтение ранее проверенных производных. Исходник остаётся в закрытом Storage.

Добавлены 11 ролей декоративных элементов и фильтр Asset Library. Паспорт хранит область вписывания с исходными пропорциями, положение, привязку, смещения, поворот, отражение, слой, непрозрачность, исходные заливки или сплошной цвет через альфа-маску. Браузер показывает геометрический bbox, выход за viewBox или допустимую область и пересечение с содержимым. Оценка контраста и границ эффектов остаётся визуальной. Проверенная производная видна отдельно и в карточке форума на прозрачном, светлом, тёмном или пользовательском фоне и при разных ширинах. При добавлении в рамку сохраняется точная ссылка на ревизию. Публичный Runtime добавляет декор к существующему оформлению роли через неизменяемый адрес D11, без чтения исходника и компиляции на запросе. Модульная геометрия и расчёт адаптивных рамок в Runtime остаются задачей COMPLETE-07.

Файлы ATF: `adaptivethemeframework.php`, `admin.php`, `frames.php`, `manifest.php`, `assets/studio-workspace.{css,js}`, `src/Application/{AssetManager,ForumPreview,RecipeEditor,StudioV1,SvgStudio,Workspace}.php`, `src/Assets/{Catalog,Decoration,Media,SvgInspector}.php`, `src/Build/{BuildJob,Publication}.php`, `src/Components/Recipe.php`, `src/Frames/{Geometry,Renderer}.php`, `src/Packages/PortableGraph.php` и `src/Runtime/Panel.php`. Обновлены журнал, roadmap, Asset Package Specification, UI Specification и README. Коммит идентифицируется сообщением `ATF-TS-COMPLETE-06 Add SVG Studio and reusable decorations`.

На тестовом MyBB 1.8.41, MySQL 8.0.46, PHP 8.4.28 и Chromium 156 проверены загрузка, вставка исходника, удаление метаданных, отказ при повторяющемся ID, отображение геометрии, изменение настроек и замена SVG с сохранением контрольной суммы исходной ревизии. Отдельно подтверждены отказ для внешней ссылки и неверного CSRF, четыре вида фона, реальный компонент в Preview, выход за допустимую область и уникальность ID повторных публичных экземпляров. По штатной очереди собрана и опубликована Готика с той же ревизией декора в ролях категории и карточки форума. В публичном Runtime проверены два экземпляра, непрозрачность, маска и фактическая выдача SVG через D11. Прошли RECOVERY-07/08, адресные проверки синтаксиса PHP и JavaScript и `git diff --check`.

Проверка целевых PHP 8.1/8.5, nginx + Apache и WARP остаётся для итоговой приёмки. Статус — OWNER_ACCEPTANCE_PENDING.


### ATF-TS-COMPLETE-07 · Модульный Frame Builder

База `4cb2e622` (COMPLETE-06, PR #1339). Поставка ATF 0.49.33. Frame Builder открывает ревизию рамки из Asset Library, импортирует целый проверенный SVG через SVG Studio или собирает композицию на визуальном холсте. Доступны независимые углы и стороны, растягиваемые и повторяемые кромки, декоративные слои, привязки, зеркальное редактирование, точные координаты, толщина, безопасная область и выступ. Правила ширины могут менять набор деталей и границы. Предпросмотр использует восемь штатных сценариев форума и четыре контролируемые ширины.

Составная рамка хранится в существующем типе Catalog `frame`. Ревизия закрепляет композицию, материал, эффект и зависимости от медиа. Runtime получает проверенные интервалы геометрии из неизменяемой сборки. Фон рисуется под содержимым, верхние слои не перехватывают события мыши. За пределами проверенных интервалов применяется штатная рамка семейства. Ранее опубликованные сборки сохраняют прежнее поведение.

Файлы ATF: `adaptivethemeframework.php`, `frames.php`, `manifest.php`, `templates/member_profile.html`, `assets/studio-{visual,workspace}.{css,js}`, `src/Application/{AssetManager,ForumPreview,RecipeEditor,StudioV1,Workspace}.php`, `src/Assets/Catalog.php`, `src/Build/{BuildJob,Compiler,Publication}.php`, `src/Components/Recipe.php`, `src/Frames/{Geometry,Renderer}.php`, `src/Infrastructure/FamilyStore.php`, `src/Runtime/Panel.php`. Добавлены сценарии регрессии в `tests/atf-studio-recovery-07.php`. Обновлены журнал, roadmap, Component Contracts, UI Specification и README. Коммит идентифицируется сообщением `ATF-TS-COMPLETE-07 Add modular Frame Builder`.

На тестовом MyBB 1.8.41, MySQL 8.0.46, PHP 8.4.28 и Chromium 156 проверены перетаскивание, клавиатура, копирование, отражение, правило ширины, открытие импортированного SVG, сохранение в Asset Library и применение одной ревизии к другой роли. Через штатные сценарии Preview проверены восемь компонентов на 1440, 834, 390 и 320 px. Публичная сборка Готики прошла штатную очередь и активацию. В Chromium подтверждены постоянный размер углов и изменение длины кромок при смене viewport, отсутствие перехвата мыши, выдача точного SVG через D11 и возврат штатной рамки при недостаточной ширине. Прошла регрессия SVG Studio. Набор RECOVERY-07/08 с проверками Frame Builder прошёл на PHP 8.1.34, 8.4.28 и 8.5.14. Пройдены проверки синтаксиса затронутых PHP и JS и `git diff --check`.

COMPLETE-08 использует общий паспорт материала, подложку Frame Builder, утверждённые текстуры и точные ссылки на ревизии. Назначения конкретным экземплярам форумов и категорий входят в COMPLETE-10. Приёмка на WARP и целевой связке nginx + Apache остаётся открытой. Статус — OWNER_ACCEPTANCE_PENDING.


### ATF-TS-COMPLETE-08 · Material Editor

База `fdb41918` (COMPLETE-07, PR #1340). Поставка ATF 0.49.34. Asset Library и Frame Builder используют общий визуальный редактор Recipe. Добавлены восемь стартовых материалов, редактирование сплошной заливки и линейного или радиального градиента, остановки и источники цвета, проверенные текстуры с положением, повтором, масштабом и смешиванием, прозрачность, тени, блики, шум и свечение. Предпросмотр показывает поверхность, рамку и орнамент на трёх фонах.

Ревизию материала можно назначить семейной поверхности, подключить к редактору компонентов или применить в Frame Builder. Отдельные части рамки используют материал по маске проверенной формы. Token Manager различает исходные цвета семейства и активный пресет. Compiler закрепляет CSS и производную текстуры через существующие артефакты D11. Изменения схемы БД отсутствуют.

Изменены `adaptivethemeframework.php`, `index-surface.php`, `manifest.php`, `assets/studio-workspace.{css,js}`, `src/Application/{AssetManager,ComponentEditor,ForumPreview,MaterialEditor,Playground,RecipeEditor,StudioV1}.php`, `src/Build/Compiler.php`, `src/Components/{Layout,Recipe}.php`, `src/Families/Inheritance.php`, `src/Frames/{Geometry,Renderer}.php`, `src/Tokens/Styles.php`, `tests/atf-studio-recovery-07.php`, журнал, описание Studio, UI Specification и Component Contracts. Коммит идентифицируется сообщением `ATF-TS-COMPLETE-08 Add visual Material Editor`.

На MyBB 1.8.41, MySQL 8.0.46, PHP 8.4.28 и Chromium 156 проверены восемь образцов, загрузка текстуры, градиент и его остановки, смена цветов, сохранение и повторное открытие ресурса, отказ для неподдерживаемого смешивания, назначение семейству, нативной карточке форума и рамке. Собрана и активирована тестовая публикация. Подтверждены раздельные цвета семейства и активного пресета, одновременное применение двух разных материалов в семейной поверхности и карточке, смешивание текстуры, выдача CSS и текстуры через D11 и кликабельность карточки при 1440, 834, 390 и 320 px. Создание следующей ревизии сохранило дайджест первой и закреплённое назначение. Регрессии RECOVERY-07/08 с проверками паспорта материала и наследования выполнены на PHP 8.1.34, 8.4.28 и 8.5.14. Проверены синтаксис затронутых PHP и JavaScript и `git diff --check`.

COMPLETE-09 использует существующие эффекты Recipe, слой рамки и статическое свечение материала. Управляемый жизненный цикл анимаций остаётся задачей COMPLETE-09. WARP и связка nginx + Apache ожидают итоговой приёмки. Статус — OWNER_ACCEPTANCE_PENDING.


### ATF-TS-COMPLETE-09 · Animation Studio и библиотека эффектов

База `5eb01700` (COMPLETE-08, PR #1341). Поставка ATF 0.49.35. Animation Studio открывается из редактора семейства и Asset Library. Четырнадцать управляемых эффектов доступны в визуальных карточках. Предпросмотр поддерживает воспроизведение, паузу, остановку, повтор и три режима движения. Для назначения используются активные компоненты, поддерживаемые состояния и правила наследования. Ревизия библиотечного эффекта закрепляется в назначении. Параметры можно скопировать для локальной настройки. Коллекции объединяют сохранённые эффекты.

Playground, изолированный образец, динамические фрагменты и публичный форум используют Managed Effects Runtime. Видимость отслеживает общий наблюдатель. Декорации и анимация рамки учитываются общим бюджетом. Максимум составляет шесть эффектов в полном режиме и три в умеренном. Минимальный режим и `prefers-reduced-motion` отключают декоративное движение. Ограничены частота мерцания, число повторов и одновременно назначенных циклов.

Файлы ATF: `adaptivethemeframework.php`, `manifest.php`, `assets/studio-{visual,workspace}.{css,js}`, `src/Application/{AnimationEditor,AssetManager,Playground,PolicyEditor,StudioV1,Workspace}.php`, `src/Assets/Catalog.php`, `src/Build/{BuildJob,Compiler}.php`, `src/Families/{Inheritance,VisualPolicy}.php`, `src/Infrastructure/FamilyStore.php`, `src/Runtime/VisualAssets.php`. Для совместимости изменены `advancedalertsandmentions/{advancedalertsandmentions,manifest}.php`. Обновлены `tests/atf-studio-recovery-07.php`, журнал, roadmap, UI Specification, Component Contracts и README. Коммит идентифицируется сообщением `ATF-TS-COMPLETE-09 Add visual Animation Studio`.

На MyBB 1.8.41, MySQL 8.0.46, PHP 8.4.28 и Chromium 156 проверены карточки, пауза и повтор, системное ограничение движения, сохранение, повторное открытие и новая ревизия эффекта. Подтверждено, что назначение через ACP остаётся на исходной ревизии. Проверены применение к нативной карточке форума, штатная публикация, остановка за пределами экрана, бюджет Full/Moderate/Minimal, запуск и остановка по изменению состояния, удаление фрагментов, отключение в новой публикации и сброс к наследованию. Набор RECOVERY-07/08 прошёл на PHP 8.1.34, 8.4.28 и 8.5.14. Регрессии проверяют неподдерживаемую частоту мерцания и исключение отключённого родительского эффекта. Проверены синтаксис затронутых PHP и JavaScript и `git diff --check`.

COMPLETE-10 использует существующие назначения и различие между наследованием, локальным правилом и явным отключением. Приёмка WARP и nginx + Apache остаётся в статусе OWNER_ACCEPTANCE_PENDING.

### ATF-TS-COMPLETE-10 · Визуальные политики и наследование

База `4625e813` (COMPLETE-09, PR #1342). Поставка ATF 0.49.36. В редакторе семейства область «Визуальные политики» открывает один компонент за раз. Для параметров видны действующее и унаследованное значения и источник. Цветовой контрол, режимы Adaptive и Personal, разрешения переопределений и движение доступны рядом со сравнением сохранённого черновика и текущих правок. Сброс восстанавливает наследование от закреплённого родителя. Для индекса форума можно задать акцент, материал и рамку категории или конкретного форума.

Опубликованная сборка передаёт правила нативным областям вместе с неизменяемыми ссылками D11. AdvancedAppearance сохраняет владение пресетами, назначениями и масками. AdvancedElementTheme сохраняет канонические стихии и ограничения эффектов. При отсутствии одобренного пресета действует семейное оформление. Ограничение движения учитывает пользовательское значение, политику области и системное reduced motion. Назначения категориям и форумам используют локальные ID. Резервные копии Studio их сохраняют, перенос между установками требует сопоставления в COMPLETE-13.

Изменены ATF `adaptivethemeframework.php`, `index-surface.php`, `manifest.php`, `assets/{studio-visual.js,studio-workspace.css,studio-workspace.js}`, `src/Application/{ForumPreview,PolicyEditor,StudioV1}.php`, `src/Build/{Compiler,Publication}.php`, `src/Contracts/RuntimeV1.php`, `src/Families/{Family,VisualPolicy}.php`, `src/Packages/{FamilyPayload,PackageImport,PortableGraph}.php`, `src/Runtime/Panel.php`. Изменены AdvancedAppearance `advancedappearance.php`, `personal.php`, `post_masks.php`, `postbit_studio.php`, `studio.php`, `surfaces.php`, AdvancedElementTheme `advancedelementtheme.php` и `tests/atf-studio-recovery-07.php`. Обновлены журнал, roadmap, README, UI Specification и Component Contracts. Коммиты `a8bdc1ec` и `ATF-TS-COMPLETE-10 Restore policy control contrast`.

На MyBB 1.8.41 с MySQL 8.0.46, PHP 8.4.28 и Chromium 156 проверены сравнение без записи, сохранение через ACP, отказ для недопустимого цвета, движения и ID форума, штатная сборка и публикация. Проверены вычисленные стили на публичных страницах профиля, темы, классического постбита и индекса. После публикации сброса локального правила форум получил акцент категории. На дочернем семействе проверены источник унаследованного значения, переход от Adaptive к Personal, разрешённый акцент одобренного пресета, отказ посетителя от чужого оформления, переключение семейств и восстановление родительской политики после публикации. Регрессии RECOVERY-07/08 на PHP 8.1.34, 8.4.28 и 8.5.14 дополнены проверками наследования, явного запрета переопределений, сброса, источника правила форума, ограничения движения и языковых ключей. Проверены синтаксис затронутых PHP и JavaScript и `git diff --check`.

Старые сборки получают новые правила при повторной публикации. Браузерная проверка проводилась на штатных шаблонах ATF с классическим постбитом. COMPLETE-11 использует визуальные карточки, источник значений и сравнение в Sandbox для общей работы над Workspace и Preview. WARP, nginx + Apache и ручная итоговая приёмка — OWNER_ACCEPTANCE_PENDING.

### ATF-TS-COMPLETE-11 · Оформление категорий и отдельных форумов

База `671eacf2` (COMPLETE-10, PR #1343). Поставка ATF 0.49.37. В редакторе семейства область «Категории и форумы» показывает иерархию MyBB. У экземпляра можно переопределить фон, рамку, материал, орнамент, типографику, цвета, геометрию и эффект. Можно скопировать действующее оформление другого экземпляра или сбросить собственное к наследованию. Приоритет идёт от семейства к типу компонента, затем к категории и к отдельному форуму. При публикации действуют разрешения ресурсов, существующая проверка назначения и ограничения Managed Effects. Обновляются карточки индекса и заголовок страницы форума.

Старый маршрут ACP продолжает редактировать исходные карточки и ведёт в Studio. Studio переносит фон в выбранный черновик через очередь D11 с сохранением исходной записи и параметров. Незаданные фоновые параметры сохраняют прежнее оформление. Анимированный GIF остаётся доступен через прежний маршрут и не преобразуется в статичный файл при переносе. Пакет нового семейства показывает исходные пути и требует выбрать отдельные категории и форумы того же типа или явно пропустить запись. Установка создает черновик. Сопоставление не изменяет дерево, права или содержимое MyBB. Обновление уже установленного пакета с такими назначениями остаётся в COMPLETE-13.

Изменены ATF `adaptivethemeframework.php`, `admin-forum-images.php`, `forum-images.php`, `index-surface.php`, `manifest.php`, `assets/studio-{visual,workspace}.js`, `src/Application/{ForumPreview,PackagePanel,Playground,PolicyEditor,StudioV1,Workspace}.php`, `src/Build/{BuildJob,Compiler}.php`, `src/Families/VisualPolicy.php`, `src/Infrastructure/FamilyStore.php`, `src/Migration/ForumImages.php`, `src/Packages/{ArchiveV2,PackageImport,PortableGraph}.php`, `src/Runtime/Panel.php` и `tests/atf-studio-recovery-07.php`. Обновлены журнал, roadmap, README, Asset Package Specification, Component Contracts и UI Specification. Сообщение коммита `ATF-TS-COMPLETE-11 Add family-specific forum appearance`.

На MyBB 1.8.41, MySQL 8.0.46, PHP 8.4.28 и Chromium 156 проверены реальные имена и иерархия в ACP, сравнение плиточного, полноширинного и мобильного вариантов, перенос старого фона, сохранность исходной записи, копирование и сброс. Штатная публикация подтвердила геометрию, типографику, орнамент через D11, заголовок страницы форума, локальную анимацию и её остановку при reduced motion. Переключение опубликованных семейств изменило оформление одной и той же карточки форума. Через штатные ACP и очередь проверены экспорт, загрузка, инспекция и установка пакета с назначением категорий и форумов с другими MyBB ID. Worker использует временный файл PHP для ZIP в режиме хранения в БД. Регрессии на PHP 8.1.34, 8.4.28 и 8.5.14 включают явное отключение фона, каскад категории, границы геометрии, корректное и ошибочное сопоставление ID. Выполнены проверки синтаксиса затронутых PHP и JavaScript и `git diff --check`. Итоговая ручная приёмка на WARP и связке nginx + Apache — OWNER_ACCEPTANCE_PENDING.

Дальнейшая работа Workspace и Preview сохранена в том же roadmap. Она опирается на карточку редактора, сравнение черновика и проверки текущей версии.

### ATF-TS-COMPLETE-12 · Рабочая область Studio

Базой служит `d5d50224` после слияния COMPLETE-11. В Workspace связаны дерево страниц и компонентов, штатный Forum Preview, Inspector и профильные редакторы. Inspector показывает источник сохранённого свойства и объясняет защищённые области. В том же сценарии сохраняются выбранный компонент и положение Preview. Масштаб сохраняется в текущем сеансе браузера для открытой ревизии. Опубликованные ревизии доступны для просмотра с Inspector только для чтения.

В тестовом черновике прежнее несовместимое значение `order` привело к `TypeError` в Inspector и общей ошибке загрузки с кодом `d682615cb926223e9421cf43`. Теперь Studio диагностирует компонент отдельно, поддерживает прежний допустимый порядок трёх слотов карточки и даёт явно убрать несовместимые локальные правила, сохраняя другие настройки. Неподдерживаемый JSON ревизии оставляет доступными навигацию и историю. Для диагностики PHP регистрирует этап, причину, действие или компонент и корреляционный идентификатор. Журнал WARP по `30ef8befd142cc78d6821f45` недоступен, поэтому исходную причину по этому коду подтвердить не удалось.

Preview использует штатные представления редактора сообщения, анкеты, результата боя и статистики. Модульные рамки в сетке следуют размеру карточки через Geometry/Renderer, как в публичном Runtime. При открытии Workspace начальные значения фиксируются после инициализации редакторов, чтобы смена устройства не создавала ложные конфликты областей.

Изменены ATF `adaptivethemeframework.php`, `admin.php`, `index-surface.php`, `manifest.php`, `assets/{studio-visual.js,studio-workspace.js,studio-workspace.css}`, `src/Application/{ComponentEditor,Diagnostics,ForumPreview,Playground,StudioV1,Workspace}.php`, `src/Components/{Layout,VisualContract}.php`, `src/Families/Family.php`, AdvancedThreadFields `advancedthreadfields.php` и `application-presentation.php`, регрессия `tests/atf-studio-recovery-07.php`, журнал, roadmap, README, UI Specification и Component Contracts. Основной коммит `4d4c4851`, регистрация результата боя в Inspector `98bf5006`. Стабилизация сохранения и истории зафиксирована коммитом `Keep Workspace history usable after refreshing linked editors`.

- `tests/atf-studio-recovery-07.php` прошёл на PHP 8.1, 8.4.28 и 8.5. Проверена изоляция ошибочного правила в Preview при строгой проверке сборки, сохранение соседней настройки и адресное восстановление наследования.
- На MyBB 1.8.41, MySQL 8.0 и PHP 8.4.28 проверены 16 сценариев по четырём ширинам 1440, 834, 390 и 320 px в Chromium. Во всех сочетаниях проверены штатный DOM, ширина документа и отсутствие активных маршрутов форм и внешних скриптов в Preview.
- На стенде повторно открыта несовместимая ревизия без потери данных, выполнено адресное восстановление и проверена диагностика структуры JSON `[]`. Штатное перетекание рамок, выбор карточки, переход к категории и обратно, сохранение выбора при смене ширины, вписывание и расширение проверены через ACP. Подтверждены объяснение защищённой карточки боя, сохранение отступа через общую панель, серверные undo/redo, повторное открытие и отказ при неверном CSRF-токене.

Открытая итоговая приёмка: `OWNER_ACCEPTANCE_PENDING`. Для COMPLETE-12-EXPERT остаётся проверка безопасных редакторов через общий черновик. COMPLETE-13 использует контекст Workspace, точные ревизии и сопоставление форумов из COMPLETE-11. Trusted JavaScript остаётся отдельным от управляемого Preview.

### ATF-TS-COMPLETE-13 · Три режима редактирования

База `c7b67f23` после слияния PR #1345. Поставка ATF 0.49.39. Easy показывает карточки совместимых ресурсов, поля цвета и размера, готовые рамки, материалы и базовые эффекты. Карточки изменяют то же назначение, что и список. Можно сохранить одну готовую палитру, фон или шапку в черновик по мере подготовки ресурсов. Замена и сброс отдельного назначения сохраняют остальные роли. Advanced добавляет модульную композицию, расширенные настройки материала и анимации, адаптивные свойства, источники и визуальные политики. Свойства нативных компонентов соответствуют допустимым полям контракта.

Expert открывает управляемый CSS, структурированную схему, Decor Markup, SVG, техническую геометрию, контракты и каскад по существующим разрешениям. Доверенный JavaScript вынесен в отдельную команду Workspace. Исходники требуют самостоятельного права на JavaScript, разрешения на запись черновика и явного разрешения подготовки кода. Исполнение по-прежнему требует D-05 и D-09. Безопасный Expert доступен при закрытом Trusted Code Preview. Управляемые модули CSS доступны в черновике и в закрытой сборке Preview. Действующий допуск публичной сборки сохраняется.

Все режимы показывают существующие формы общего черновика и сохраняют выбранный компонент, сценарий, незаписанные правки и историю. При возврате к ранее открытому инструменту восстанавливается его раздел. Асинхронная загрузка редактора исходника учитывает текущий фокус. Переход из исходника и инспектора каскада открывает тот же токен в Expert. Сборка восстанавливает порядок защищённых слотов из совпадающего зарегистрированного контракта после чтения канонического JSON. Этот путь использует прежние сохранённые входы сборки.

Изменены ATF `adaptivethemeframework.php`, `manifest.php`, `assets/studio-workspace.js`, `assets/vendor/codemirror/{editor.mjs,studio-codemirror.js}`, `src/Application/{AnimationEditor,ComponentEditor,Diagnostics,Expert,MaterialEditor,PolicyEditor,RecipeEditor,StudioV1,Workspace}.php`, `src/Build/BuildJob.php`, `src/Families/Family.php`, `src/Infrastructure/FamilyStore.php` и `tests/atf-studio-recovery-07.php`. Обновлены README, UI Specification, roadmap и журнал. Коммиты реализации `dc62a7a7`, `7f161a58`, `f4ed8cea` и `0a7f207b`.

На MyBB 1.8.41, MySQL 8.0.46 и PHP 8.4.28 проверены через штатный ACP совместный кандидат токена, CSS и адаптивной геометрии, отказ CSS вне разрешённой области, отказ при неверном CSRF и закрытый доступ к подготовке Trusted JavaScript по умолчанию. Проверены сохранение Decor Markup, отклонение перестановки защищённого слота, Preview декора и отражение изменений схемы в визуальном Token Manager. Проверенная ревизия с CSS и Decor Markup дошла до готового артефакта закрытой сборки через задачу MyBB. Повтор операции подтвердил исправление порядка слотов. В Expert открыт только для чтения CSS готового артефакта. Проверены подготовка ресурса, разрешение совместимости, назначение одной палитры в черновик, Preview и сброс назначения.

Браузерный сценарий Chromium 156 прошёл переключения трёх режимов с выбранной карточкой форума и незаписанными базовым отступом, адаптивным отступом и CSS. Подтверждены общий Preview, сохранение и повторное открытие управляемого CSS, серверные undo/redo, визуальная правка материала с локальным undo/redo и возврат в раздел политик. Проверены видимость Frame Builder и технической геометрии в своих режимах, переход из CodeMirror к общему полю токена, подписи RU/EN и самостоятельный пункт доверенного JavaScript.

`tests/atf-studio-recovery-07.php` и режим `trusted-authoring` прошли на PHP 8.1.34, 8.4.28 и 8.5.14. Проверены синтаксис изменённых PHP и JavaScript, сборка локального CodeMirror и `git diff --check`.

Открытая итоговая приёмка на WARP и стеке nginx + Apache — `OWNER_ACCEPTANCE_PENDING`. Для следующей задачи COMPLETE-13-PACKAGES нужны общая модель черновика, точные ревизии ресурсов и сопоставление форумов из COMPLETE-11. Пакетный сценарий должен сохранять безопасные исходники и прежние данные, а доверие к JavaScript проходить отдельную проверку. Нумерация сохраняет запись задачи пакетов и резервного копирования под суффиксом `13-PACKAGES`.

### ATF-TS-COMPLETE-14 · Нормализация интерфейса ACP

База `a855fb5f` после слияния COMPLETE-13. Поставка ATF 0.49.40. Маршруты ACP используют общие панели, кнопки, иконки и палитру AF. Workspace показывает имя и состояние ревизии, режимы, сохранение и административные команды отдельными группами. Фокус и активные состояния различимы при узкой области ACP. Библиотека и файловый менеджер возвращают в открытое семейство и показывают локализованные пустые состояния. В управлении восстановлены подписи пакетов, кнопки валидации и технического сравнения. Экспертные исходники и сведения о сборках, SVG и пакетах доступны в раскрываемых блоках.

Готовность Studio показывает состояние редактора, хранилища, очереди, загрузки медиа, доверенного предпросмотра и публичного применения. Из карточек доступны проверка или исправление хранилища и задачи, условия Trusted Preview и переход к публикации выбранного семейства. Диагностические коды и характеристики окружения доступны в подробностях. Тестирование использовало сохранение и права существующих подсистем AF, Media, Workspace и задач MyBB.

Код `0f5d89d8`, `39c95393`, `0120892e` и `135ffeb5`. Изменены ATF `adaptivethemeframework.php`, `admin.php`, `manifest.php`, `assets/studio-workspace.{css,js}`, `src/Application/{AssetManager,BuildPanel,Diagnostics,FileManager,PackagePanel,StudioText,SvgStudio,Workspace}.php`. Обновлены журнал, UI Specification, roadmap Studio и документы аддона README и INTEGRATIONS. В roadmap под COMPLETE-14 зафиксированы две области, UI и уже запланированная миграция.

На изолированном MyBB 1.8.41 с MySQL 8.0.46, PHP 8.4.28 и Chromium 156 проверены основные разделы ACP в RU/EN при окнах 1440 и 760 px. Пройдены 80 сочетаний экрана, локали и ширины. Дополнительно пройдены 30 сочетаний RU/EN для маршрутов библиотеки, создания семейства, Workspace и готовности при окне 600 px и 6 проверок форм пакетов на трёх ширинах. Проверены клавиатура, контраст, длинные подписи, пустая папка, пустой поиск, ошибка дубликата папки, загрузка и сохранение черновика с повторным открытием, пагинация 125 ресурсов и управляемый Preview. Через ACP и штатную задачу MyBB проверены загрузка SVG, просмотр проверенной производной, сохранение геометрии и повторное открытие, валидация и сборка ревизии, предпросмотр закрытого артефакта и размещение исходного CSS в техническом блоке. Контрольные снимки сохранены в рабочей области Cloud.

Выполнены `tests/atf-studio-recovery-07.php` в основном режиме и `trusted-authoring`, синтаксис изменённых PHP и JS и `git diff --check`. Публичная публикация, WARP, целевая связка nginx + Apache, PHP 8.1 и PHP 8.5 остаются в матрице следующего сквозного прогона. `OWNER_ACCEPTANCE_PENDING`. COMPLETE-13-PACKAGES и миграция сохраняют собственные проверки обновления пакетов, реальных провайдеров и обратимости. Для COMPLETE-15 используются нормализованные маршруты ACP, локализованные состояния и браузерная матрица.

### ATF-TS-COMPLETE-15 · Интеграции, пакеты и переносимость

База `fd1adec8` после COMPLETE-14. Реализация 0.49.41 зафиксирована в `fc29e796` и `d121d202`. Экспорт переносит граф семейства, совместимые назначения с порядком выбора и, по выбору администратора, историю до экспортируемой ревизии. Новые пакеты используют собственные идентификаторы областей оформления. При обновлении используются прежнее сопоставление из локальной установки и новое подтверждённое сопоставление. Независимые локальные и входящие изменения объединяются. Результатом служит отдельный черновик для проверки и публикации. ACP отдаёт архив как приватное бинарное вложение.

Изменены `inc/plugins/advancedfunctionality.php`, `inc/plugins/advancedfunctionality/local-fonts.php`, ATF `adaptivethemeframework.php`, `admin.php`, `manifest.php`, `src/Application/{PackagePanel,Workspace}.php`, `src/Infrastructure/FamilyStore.php`, `src/Packages/{ArchiveV2,PackageImport,PackageJobs,PackageMerge,PortableFonts,PortableGraph,ThemePack}.php` и `tests/atf-studio-recovery-07.php`. Обновлены спецификация пакетов, roadmap и журнал Studio, README и INTEGRATIONS аддона.

| Область | Фактически выполненная проверка |
|---|---|
| Очередь, хранилище и пакеты | MyBB 1.8.41, штатный обработчик `task_af_atf_operations`, MySQL 8.0.46 и PHP CLI 8.4.27. Запуск с БД и с раздельными физическими каталогами. Проверены экспорт, предварительная проверка, Standalone и Linked, блокировка отсутствующей точной Linked-ревизии, импорт старых v2-ключей и матрицы без порядка, сохранение истории и назначений, обновление с сохранением независимой локальной правки, отказ при изменении сопоставления, повтор без дублирования семейства. Сценарий очереди с БД выполнен также на PHP CLI 8.1.34 и 8.5.12. PHP 8.5.12 сообщил о двух устаревших приведениях типов в штатном `inc/functions.php` MyBB 1.8.41. |
| AF_LocalFonts | Штатный владелец проверяет заголовок и SHA-256. Успешный импорт оставляет файл. При конфликте slug после добавления нового шрифта транзакция откатывается и новый файл удаляется. Удаление сверяет ссылки семейств и типографических ревизий. |
| HTTP ACP | Локальный HTTP-вызов обработчика скачивания. Проверено побайтное совпадение SHA-256 с результатом очереди, приватное кэширование, отказ другому актору и запросу без права, ответ 405 для POST. Через multipart выполнена загрузка пакетов палитры и семейства v1 с проверкой контрольной суммы на обоих вариантах хранения. |
| AdvancedMenu, FastNews, AdvancedAppearance, игровые поверхности, общая модалка и реестр | Chromium в фикстуре Preview с реестром и установленными исходниками владельцев. Проверены навигация, шапка AFN, профиль, инвентарь, магазин, боевой результат ACS, лист персонажа и общая модалка. Проверено открытие и закрытие диалога. Проверены формы сопоставления RU/EN при 390 и 1280 px и мобильный Preview форума. |
| AdvancedElementTheme, Gallery, Visual API | Локальный запуск штатных PHP-обработчиков с данными фикстуры. Для ElementTheme проверены область профиля, одно чтение подготовленного кэша при повторном вызове и однократная выдача CSS. Для Gallery проверена выдача CSS и JS редактору аватара и отсутствие выдачи без точки входа. Для Visual API проверены условная выдача, подавление дубля JS, повторный вызов, неактивное семейство и отсутствие загрузки `Compiler` в этом сценарии. |
| Лимиты и совместимость | MySQL в контейнере с ограничением 512 МиБ и 1 CPU, буфер InnoDB 64 МиБ. Для проверенного пакета PHP ограничен 64 МиБ, очередь 32 МиБ и 3 с на шаг, пик выделений PHP 10 МиБ на PHP 8.4.27. С пакетом из 80 назначенных ревизий подготовка, экспорт и предварительный импорт прошли в том же лимите шага. Подготовка входных данных и три задания заняли 5,638 с при пике 16 МиБ. Адресный lint и фикстура `tests/atf-studio-recovery-07.php` в основном режиме и `trusted-authoring` прошли на PHP CLI 8.1.34, 8.4.27 и 8.5.12. Выполнен `git diff --check`. |

`OWNER_ACCEPTANCE_PENDING`. Нужны установленный форум со всей матрицей владельцев, реальные записи AFN, Appearance, ElementTheme, галереи и игровых аддонов, полная проверка публикации и отката, HTTP и Ajax на nginx + Apache, пределы для больших библиотек и весь протокол миграции. Сценарии Preview и точечные проверки владельцев дают частичную проверку интеграций. Для COMPLETE-16 требуется этот снимок кода, проверенная сборка на целевой среде, итоговая матрица gates и решения владельца о допуске Runtime, Legacy и Trusted JavaScript.

### ATF-TS-COMPLETE-16 · Предварительная сверка

Проверенная база `c080c11a` содержит COMPLETE-00–15 и AFM-MENU-FIX-01. Первая сверка охватывала [контракт D11](ATF_THEME_STUDIO_TECHNICAL_ARCHITECTURE.md#atf-ts-d11--хранение-ресурсов-и-выдача). Классификация ниже относится к исходной реализации. Дальнейшая сверка использует полное ТЗ COMPLETE-16, включающее D11.

| Участок D11 | Статус | Фактическая реализация |
|---|---|---|
| Закрытое хранение и прежний файловый режим | IMPLEMENTED | `Infrastructure/Storage.php` выбирает закрытую БД по умолчанию и сохраняет отдельно настраиваемый файловый режим. Проверка и чтение объектов используют существующие размер и digest. |
| Назначение файлов на настроенный том | IMPLEMENTED | `Storage::uploadsDirectory()` разрешает относительный или абсолютный `uploadspath`, генерирует корень и проверяет сегменты управляемых папок. `Assets/ManagedFiles.php` связывает копии с каталогом и ревизиями. |
| Восстановление и перенос | PARTIAL | `ManagedFiles::preview()` читает запасную копию производной из закрытого Storage, а `recover()` восстанавливает отдельный файл при доступном корне. Если база содержит отметку об инициализации, а на новом томе нет корня установки, `uploadsDirectory()` сообщает об отказе и не создаёт корень заново. Это защищает от записи при исчезновении тома. Штатный перенос с восстановлением только БД требует отдельного подтверждённого пути. |
| Диагностика закрытого и физического контуров | PARTIAL | `Storage::inspect()` проверяет закрытый контур, а `Application/FileManager.php` сообщает о проблемах физической области через отдельную проверку. Результат готовности БД сам по себе не подтверждает доступность настроенного тома. |
| Публикация, выдача и сохранение истории | IMPLEMENTED | `Build/Publication.php` использует принятую сборку и проверку поколения. `Runtime/PublicAssets.php` фиксирует разрешённые производные, сверяет журнал публикаций при выдаче и читает закрытую копию при недоступности физической. Очистка сохраняет зарегистрированные производные для отката. |

Существующая фикстура `tests/atf-studio-recovery-07.php` и её сценарий `trusted-authoring` прошли на PHP CLI 8.5.12 и 8.1.34. Chromium 156 на документе из штатной фикстуры Preview подтвердил наличие карточек форума, русской подписи, меню и соответствие управляемого скрипта его CSP на 320, 390, 834 и 1440 px. На разметке рендера с тестовыми адресами штатный JS AdvancedMenu перенёс основные и дополнительные пункты в отдельные списки на 390 px и вернул их в исходном порядке на 1440 px. Сохранение размещения через ACP и БД, перенос файлового тома, полный Runtime с откатом и регрессия на установленном MyBB остаются непроверенными в этой сверке.

#### D11 · Сверка приложенного ТЗ и изменения 0.49.42

| Требования | База | Результат адресной сверки и изменения |
|---|---|---|
| A.1, A.3.1–9, 11–13, 15, 18–20 | IMPLEMENTED | Основной режим использует настроенный MyBB `uploadspath`, закрытую БД, отдельную область ATF и управляемый HTTP-маршрут. Канонизация учитывает абсолютные и относительные настройки и корневую ссылку. Родительский каталог, Legacy, Gallery и AF_LocalFonts остаются у своих владельцев. |
| A.3.10, A.8, A.9 | PARTIAL | Первое создание было отложено до записи, а при восстановлении одной БД требовался старый физический корень. `Storage` и жизненный цикл ATF теперь готовят новый стандартный каталог при установке и обновлении. Для уже известной установки ACP позволяет подтвердить текущий том и проверить запись. Доступно отдельное подтверждение удаления физических копий перед удалением аддона. |
| A.3.14, A.6 | PARTIAL | ACL, CSRF, карантин, ограничения Media, маршруты SVG и отдельная изоляция Trusted JS уже применялись. Дополнены проверки разрешённых сегментов и прав управляемых каталогов, статус контроля целостности и защита от подтверждения сменившегося корня. |
| A.3.16–17, A.7 | DEFECTIVE | У совместимого файлового режима была зависимость от жёстких ссылок на одном устройстве. `Storage` синхронизирует и проверяет временную копию в назначении, затем использует переименование внутри его файловой системы. В штатном режиме сохранены регистрация разрешённых производных, CAS, откат и выдача закрытой копии. |
| A.4, A.5 | IMPLEMENTED | `ManagedFiles` оперирует деревом и физическими копиями каталога. `FileManager` использует штатную очередь для загрузок. Назначения ссылаются на ревизии. Отдельный файл можно перемещать, копировать и восстанавливать с проверкой зависимостей. |
| A.10 | PARTIAL | В готовности ACP появились физическая область, разрешение записи, фактическое назначение и режим выдачи. В файловом менеджере различаются потерянная копия, ошибка целостности, отсутствующий оригинал и причина блокировки очереди. |

Изменены ATF `adaptivethemeframework.php`, `manifest.php`, `src/Application/{Diagnostics,FileManager,StudioText}.php`, `src/Assets/ManagedFiles.php`, `src/Infrastructure/Storage.php`, архитектура, roadmap, план приёмки, README и этот журнал. Миграция таблиц для D11 не требуется.

**A.11, выполнено.** На установленном MyBB 1.8.41, MySQL 8.0.46, PHP 8.5.12 и Chromium 156 без Gallery проверены автоматическая подготовка локального корня, дерево папок, загрузка SVG, штатный `task.php` и сохранение проверенной ревизии. Через ACP изменён `uploadspath` на отдельную файловую систему tmpfs. На пустом назначении проверены доступность миниатюры из БД, отказ автоматической записи, отказ запроса без CSRF, подтверждение и пробная запись, восстановление с прежними ID и ревизией, повтор без смены ключа, восстановление повреждённой копии, корневая ссылка и возврат на местный диск. Отдельное подтверждение очистки удалило управляемую копию при сохранении записи каталога и постороннего файла. Совместимый файловый режим отдельно прошёл пробу, архивирование между устройствами, запись CSS с проверкой digest и повтор.

**A.11, ограничения.** Реальную сетевую файловую систему, независимый сервер, боевой nginx + Apache и одновременный отказ хранилища и БД предстоит проверить отдельно. Перенос только БД воспроизведён сменой пути в установленном форуме при сохранении базы и пустом файловом назначении. Это проверка восстановления на новой файловой системе в одной тестовой установке.

**A.11, публикация.** Через штатный ACP и очередь MyBB проверены черновик на основе Готики, назначенный пресет, валидация, сборка, просмотр, отказ до принятия, публикация скрытой версии, отдельная доступность и фактический CSS на публичной странице. Проверены неизменяемый URL, digest, MIME, `nosniff`, GET/HEAD, 304 и отказ POST. Затем изменён токен, опубликована вторая сборка и выполнен откат к первой с прежним URL. Далее COMPLETE-16 использует этот снимок для комплексной регрессии.

#### COMPLETE-16 · Матрица итоговой поставки

Исходное состояние `c080c11a` включает COMPLETE-00–15 и AFM-MENU-FIX-01. Поставка ATF 0.49.42, AdvancedMenu 1.0.5 и Advanced Alerts and Mentions 1.1.4. На стенде установлены MyBB 1.8.41, MySQL 8.0.46, PHP 8.5.12 для ACP и форума, PHP 8.1.34 для фоновой задачи и Chromium 156. Шлюз nginx 1.28 → Apache 2.4.72 → тестовый PHP проверялся отдельно. В таблице указан фактический объём каждого прогона.

| Раздел ТЗ | Статус | Что проверено |
|---|---|---|
| A.3–A.11 · Хранилище | PASS | Локальное и отдельное файловые устройства, абсолютный и относительный путь, корневая ссылка, пустой том, временная потеря тома, проверка целостности и восстановление прежней ревизии из БД. Блокируются выход из корня и внутренняя ссылка. Проверены подтверждение новой области, отказ без CSRF, ограниченная очистка физических копий, сохранность каталога и постороннего файла. Отдельной пробой подтверждены фактический отказ записи для непривилегированного пользователя и заполненный tmpfs с успешным повтором после освобождения места. После смены `bburl` опубликованный ресурс выдаётся с нового имени хоста через nginx и Apache с прежним digest и байтами. |
| B.3.1–4, B.4 · Установка, обновление и миграции | PASS | Чистый MyBB с установкой ATF на базовом main, затем штатное обновление ATF до 0.49.42. На стенде выполнены M1–M4 и повтор M2 при существующем черновике, сохранены контрольные значения. Все шесть системных семейств собраны, приняты и проверены публичным CSS. Создано семейство с нуля и семейство на основе Готики. |
| B.3.5–14, B.5–8 · Файлы и визуальные ресурсы | PASS | В ACP проверены создание папки, загрузка и проверка SVG, поиск, перенос с прежним ID, копирование с новым ID, переименование и удаление с подтверждением. Созданы и открыты повторно палитра, фон PNG, материал и анимация. В Frame Builder указателем добавлен угловой декор, применён материал, сохранена и восстановлена геометрия. Карточка с рамкой отображается в Preview на 390 px. |
| B.3.15–19, B.9–12 · Компоненты, политики, Workspace | PASS | Проверены свойства компонента, сохранение в Preview, отказ устаревшей записи, undo/redo, копирование политики форума и сброс к наследованию. Проверены назначения Personal, AdvancedElementTheme и анимации. В Workspace выбор с клавиатуры сохраняется при переходе Easy → Advanced → Expert. В безопасном Expert Trusted JavaScript закрыт по умолчанию. В управляемом Preview модальное окно открывается и закрывается с клавиатуры. Отказ при неверном CSRF проверен. |
| B.11 и B.18 · Адаптивность | PASS | В Chromium выполнены 16 сценариев × 1440, 834, 390 и 320 px. Проверены штатные ответы, разметка и отсутствие горизонтального переполнения. Игровые сценарии используют реальные представления владельцев и подготовленные данные Preview. |
| B.13 · Предпочтения | PASS | Мобильный AdvancedMenu показывает опубликованные семейства и зависимые варианты. Проверены разные наборы вариантов, возврат к сохранённому фону семейства, сброс гостем, отсутствие форматных параметров, отказ неподходящего значения и сохранение палитры и фона участника в MySQL с восстановлением после повторного входа. |
| B.14 · AFM-MENU-FIX-01 | PASS | Через ACP и SQL проверены размещение и порядок переключателя аккаунтов и уведомлений, обновление страницы, повторный вход, отключение и включение Advanced Alerts and Mentions с повторной регистрацией, переход desktop → mobile → desktop. Создан связанный аккаунт и выполнено переключение. Расположение и порядок в БД сохранились после смены аккаунта, оформления, перехода от администратора к участнику и двух циклов обновления подсистемы уведомлений. |
| B.18 · Язык ACP | PASS | В штатном ACP открыты английские и русские подписи файлового раздела и готовности. Ядро MyBB на русском прогоне использовало английский резервный набор. |
| B.15 · Публикация, откат и Safe Mode | PASS | Проверены черновик, сообщение о незаполненных обязательных ролях, сборка, проверка и Preview. Публикация до приёмки отклонена. Приёмка привязана к точному hash. Публикация и пользовательская доступность включаются раздельно. Runtime выдал CSS и PNG с ожидаемыми digest и MIME. Выполнены переход между двумя сборками, откат к первой, восстановление после Safe Mode и выдача при временной потере тома. Через nginx и Apache проверены неизменяемый ETag, условный GET, CSP, `nosniff` и отказ POST. |
| B.16 · Интеграции | PASS | Проверены ACP и публичный Runtime AdvancedMenu, актуальный ресурс шапки AdvancedFastNews, Personal, AdvancedElementTheme и штатные представления установленных Editor, Profile, CharacterSheets, Inventory, Shop, Combat и анкеты в Preview. |
| B.17 · Пакеты | PASS | После обновления импорт выключен по умолчанию. Настройка включена через обычный ACP. Экспорт семейства с историей скачивает владелец, посторонний запрос отклоняется. Проверены инспекция зависимостей и импорт в самостоятельный черновик с исторической ревизией. |
| B.20 · Совместимость и безопасные маршруты | PASS | `tests/atf-studio-recovery-07.php` в режимах default и `trusted-authoring` выполнен на PHP 8.1.34 и 8.5.12. Нативная задача MyBB на 8.1.34 оставила heartbeat и обработала элемент очереди. В установленном ACP проверены контроль CSRF и доступа к пакету, отклонение SVG с недопустимыми атрибутами, разрешённый SVG, а также изоляция ошибки и выдачи. |
| B.15, B.19 · Разделение и загрузка | PASS | После выключения Studio проверенная сборка оставалась доступна на публичном форуме. На повторных запросах активный CSS подключался один раз, байты совпали, размеры очереди и реестра сборок сохранились. |
| A.11, B.19 · Производительность и инфраструктура | BLOCKED_ENVIRONMENT | WARP с 2 CPU/4 ГБ, реальный NAS, независимый сервер восстановления и производственный PHP handler недоступны. Проба отдельного тома, файловый режим и локальная прокси-цепочка пройдены в описанном объёме. |
| B.16–20 · Открытые сочетания | NOT_RUN | Игровые действия с реальными персонажами/транзакциями, все сочетания Ajax и отключения владельцев, полный повтор прежних пакетов v1 в браузере, производственный профиль SQL и накопления обработчиков, WARP-код корреляции `30ef8befd142cc78d6821f45` без его журнала. Одновременный отказ БД и тома, совместную запись аватаров, вложений и Gallery в этом прогоне не моделировали. |
| D.2 · Итоговая приёмка | OWNER_ACCEPTANCE_PENDING | Владелец проверяет установку на WARP, Runtime, Legacy, шаги восстановления и отдельное решение по Trusted JavaScript. Порядок действий и признаки дефектов описаны в [плане приёмки](ATF_MANUAL_ACCEPTANCE_PLAN.md#24-итоговая-приёмка-studio-completion). |

**Обнаружено и перепроверено.** До исправлений явное восстановление старых физических копий после смены пути не работало без старого тома, а совместимый режим предполагал один файловый раздел. Исправления и контрольный прогон D11 зафиксированы в `595507be`. В регрессии исправлены отсутствие штатной настройки импорта в ACP, локализация обязательных назначений и перехват активации управляющих кнопок модального окна инспектором. Исправления зафиксированы в `5405c1ab`. Создание связанного аккаунта на MySQL в строгом режиме вернуло 500 из-за обязательных полей уведомлений. Коммит `10854323` исправляет их и обновляет Advanced Alerts and Mentions до 1.1.4. После штатного обновления и его повтора успешно проверены значения полей, сохранение порядка меню, создание связанного аккаунта и переключение. MyBB в этом сценарии явно разрешал общий email, как требует форма создания связанного аккаунта. По результатам описанных прогонов известных блокирующих дефектов Studio не осталось.

**Изменённые файлы регрессии.** В аддоне ATF изменены `manifest.php`, `assets/studio-visual.js`, `src/Application/{FileManager,PackagePanel,StudioV1}.php`, `src/Infrastructure/{Operations,Storage}.php`. Для совместимости изменены `advancedalertsandmentions/{advancedalertsandmentions,manifest}.php`. Обновлены `tests/atf-studio-recovery-07.php` и существующие README, журнал, roadmap, архитектура и план приёмки. Полный список D11 приведён выше. ATF сохраняет свою схему. При обновлении добавляется одна настройка MyBB. Advanced Alerts and Mentions 1.1.4 разрешает NULL в `users.af_aam_disabled_types` и `users.af_aam_prefs` при повторном включении через ACP. Прежние данные не переписываются. Рабочие записи, настройки, файловые каталоги и историю сохраняет существующий механизм обновления AF. Инструкции подготовки, обновления и восстановления приведены в [README](README.md). Следующий этап зависит от установки именно этой поставки на WARP и результатов §24 плана приёмки.

### ATF-TS-UAT-RECOVERY-01 · Кандидат 0.49.43

Ветка `atf-ts-uat-recovery-01` создана от `4f12aa66f3b791918400c34b1168cb1edf943064`. Первый прогон выполнен на 0.49.42 с компилятором 19. Повторный прогон использует кандидат 0.49.43 с компилятором 20. Проверены исходный стенд, отдельная чистая установка и отдельная установка из исходного релиза 0.49.42. Для D11 поднята отдельная копия форума с другим путём установки и origin. Для ACP и форума использован MyBB 1.8.41 с PHP 8.5.12, для запуска задачи из CLI — PHP 8.1.34. MySQL 8.0.46 использовал `STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. Браузерные проверки выполнены в Chromium на реальном ACP и форуме стенда. Для SVG использован собственный образец с внешним объявлением DTD, 64 путями и трансформациями. Файл `2031230.svg` в Cloud-среде отсутствовал.

Подтверждены и исправлены следующие причины:

- MyBB завершал административный вызов задачи, а ATF выходил до чтения очереди. Запуск из Task Manager теперь проверяет CSRF, право MyBB на задачи и право безопасности ATF. Heartbeat вычисляется по времени того же сервера БД, который его записал. Просроченность расписания при свежем чтении показана как ограничение. Отсутствие завершённых заданий допускает первую операцию после чтения очереди.
- Целочисленные варианты ширины блока FastNews передавались в экранирование, принимающее строку. На исходной версии это приводило к `atf.workspace_type` при открытии политик с опубликованной шапкой. После исправления редактор открывается с теми же данными.
- При загрузке Workspace каталог снимал метаданные FastNews до подключения нативного рендерера шапки. После исправления шапка выбирается в Preview и открывает свойства соответствующего блока.
- SVG Studio закрывал карточку ресурса без ревизии. Проверка SVG отклоняла также внешнее объявление DTD и числовые трансформации. Поддерживаемые внешние объявления удаляются до разбора XML. Числовые преобразования проверяются по форме, размеру и бюджету. Утверждённые прежние производные остаются доступными. Новый результат проверки сохраняется отдельно, а отклонённая загрузка не может стать новой ревизией.
- Безопасные цветовые правила Expert компилировались только для Preview. Компилятор 19 включает их в публикуемую сборку после проверки тем же CSS Parser и контрактом компонентов. Проверяющий сборку сохраняет ограничения прежних компиляторов и Trusted Code. На стенде опубликованы CSS с разными хешами, а откат вернул исходный URL.
- Материал из составной рамки мог сохранить пустую карту цветов как список и упасть при следующей сборке. Обе формы пустой карты корректно читаются. При выходе за область рамки возвращаются номер элемента, сторона и величина выхода. В конструкторе подсвечивается соответствующий элемент.
- В опубликованном оформлении различаются фон семейства, выбранный файл и явное отключение изображения. Вариант без изображения следует существующей политике библиотеки. Сервер и интерфейс фильтруют назначения по выбранному семейству.
- В разделе рамок доступны существующие элементы SVG-спрайтов по семействам. Каталог при установке и штатной проверке схемы регистрирует восемь материалов, пять эффектов и девять анимаций с теми же контрактами, что у редакторов. Повторное обновление сохранило число записей и ревизий.

#### Матрица UAT-01–60

| ID | Статус | Фактическое подтверждение на стенде |
| --- | --- | --- |
| UAT-01 | PASS | В отдельной базе штатно установлен MyBB и кандидат ATF. Библиотека, задача, системные ресурсы и пользовательский черновик доступны. Первая загрузка стала операцией 1 и завершилась. M1–M4 выполнены с шестью системными семействами. Сборка Готики №2 принята, опубликована и применена на публичной странице после включения Runtime и доступности семейства. |
| UAT-02 | PASS | В отдельной установке 0.49.42 через ACP и форум подготовлены пользовательское семейство и черновики, опубликованная Готика, палитра 15, фон 14, SVG 13, папка, назначения, выбор пользователя, локальный шрифт, прежняя карточка форума и настройки AdvancedMenu. После штатного включения 0.49.43 совпали ID, digest снимков и ресурсов, опубликованный CSS, данные каталога, выбор, настройки и граф меню. Повтор подготовки схемы сохранил счётчики. Отложенная операция 4 завершилась после обновления. |
| UAT-03 | PASS | Отдельная установка 0.49.41 обновлена до 0.49.43. Существующие каталоги, пользовательские настройки 0.49.42 и прежнее оформление проверены на представительных данных. M1–M4 распознали старые Astral и фон с их прежними значениями, отложенная SVG-операция 0.49.41 завершилась после обновления, неактивная аренда оставалась пустой. Схема и задача MyBB выдержали повторное обновление. Эксплуатационные данные WARP относятся к приёмке владельцем. |
| UAT-04–09 | PASS | Завершение операции `inspect_schema` на PHP 8.1.34. Истёкшая аренда восстановлена с одной записью результата. Миграция M1–M4 создала все шесть семейств, повтор M2 использовал те же записи. Готика открыта в Studio и опубликована. Отдельный черновик создан и скопирован. Переименование копии не меняет исходное семейство. |
| UAT-10–13 | PASS | Общие инструменты Legacy и каталога открыты на встроенном Astral, его самостоятельной копии и пользовательском пресете. В расширенном режиме сохранены зоны металла и свечения и интенсивность затемнения. Проверены сброс и повторное открытие. Ревизия 62 назначена Готике и пользовательскому семейству. Chromium на опубликованной Готике вычислил `#375572`, `#C94773` и `46%` для трёх соответствующих свойств. |
| UAT-14–17 | PASS | PNG проверен очередью и сохранён в каталоге. В Chromium проверены штатный фон, явное отключение, смена Готики на Киберпанк и возврат к сохранённому выбору. |
| UAT-18–22, UAT-24–25 | PASS | Обе версии тестового SVG прошли проверку, сохранили 64 пути и стали разными ревизиями одного ресурса. Внутреннее объявление DTD отклонено, а повтор проверки продолжил существующую операцию. Отдельная проверенная загрузка отклонена администратором. Попытка создать из неё ревизию отклонена сервером. |
| UAT-23 | PASS | SVG и PNG после технической проверки созданы как ревизии 58 и 59. Повтор SVG вернул тот же media ID и операцию. Автоматическая замена создала ревизию 60 ресурса 69. При выключенной политике ручное принятие создало ревизию 61. Отсутствие или отзыв прав до обработки оставили файлы на ручной проверке. Неподдерживаемый файл остался в карантине, две прежние ревизии опубликованного SVG №44 сохранили контрольные суммы. |
| UAT-26–31 | PASS | SVG открыт в Preview. Категория получила композицию из углов и SVG из библиотеки. Недопустимый выход верхнего края на 8 px вернул идентификатор элемента, сторону и расстояние. После изменения допуска нависание прошло проверку. Публикация отрисовала две составные рамки в реальных шаблонах категории и карточки форума. |
| UAT-32–35 | PASS | Через совместимость назначены материал и эффект из встроенного каталога, затем они опубликованы. В Chromium анимация свечения запускается при наведении и останавливается при reduced motion. |
| UAT-36 | PASS | WOFF и WOFF2 добавлены через штатный ACP Advanced Editor. В Workspace проверены сохранённые назначения основного текста и заголовка, защищённый Preview и опубликованные сборки. Для двух адресов Chromium получил 200 с `font/woff` и `font/woff2`, вычислил разные семейства шрифтов, вес 400 и normal. Средствами браузерной фикстуры смоделирован 404 для WOFF2, заголовок остался видим с настроенным fallback. Удаление используемого шрифта через Advanced Editor отклонено. |
| UAT-37–42, UAT-44 | PASS | Несохранённый Expert CSS восстановился при переключении Easy → Advanced → Expert. Выбор шапки FastNews в управляемом Preview открыл свойства панели с её координатами. Разрешённый Expert CSS сохранён при выключенном Trusted Preview. Ошибочный исходник отклонён с номером строки, сохранённый CSS и версия черновика сохранились. Проверено открытие политик с опубликованным FastNews. Для форума сохранены акцент, отступ и правило свечения. Результат виден в опубликованном Runtime. |
| UAT-43 | PASS | На исходной 0.49.42 в Legacy ACP сохранён фон форума 2, включая позицию 29/44, масштаб 121, фильтры и наследуемые интенсивности. На кандидате перенос закрепил ревизию 35 и сохранил исходный JSON. Повтор вернул ту же версию черновика. Публикация вывела управляемый фон и ожидаемые параметры на реальной карточке. В открытом подфоруме Chromium подтвердил отступ категории, фон его родительского форума и собственный размер заголовка в Готике. У того же подфорума в Киберпанке применился другой акцент родителя. Исходный Legacy ACP 0.49.42 хранит для этой поверхности изображение и его параметры. Глобальные варианты семейства и прежние записи MyBB сохранены. |
| UAT-45–52 | PASS | Проверены первая и повторная активные публикации, гостевой выбор семейства, пресета и фонового изображения. Сервер вернул 409 для фона другого семейства. Откат восстановил исходный адрес CSS. Safe Mode временно убрал опубликованное оформление, а обычный режим вернул его. |
| UAT-53 | PASS | Проверены разные локальные корни uploads, копирование тома, восстановление двух реальных файлов на пустом томе, совпадение digest и идентификаторов ресурсов и ревизий. Запись в каталог, заместивший отключённый том, и запись без прав отклонены. Отдельный экземпляр в `/srv/atf-forum` на новом origin выдаёт прежний CSS с тем же digest. После переноса проверены откат и новая публикация №31. Реальный сетевой том WARP остаётся на ручную приёмку. |
| UAT-54–57 | PASS | Публикация и выдача ресурсов работали на обычном uploads в MyBB. Удаление архивированного ресурса с зависимостями отклонено, ресурс возвращён в библиотеку. PNG, SVG, CSS и Runtime работают без AVIF. Изолированный Trusted Preview отключён, управляемый Preview и Expert CSS доступны. |
| UAT-58–59 | PASS | В ACP AdvancedMenu сохранён порядок «уведомления, затем аккаунты» в дополнительном меню. Публичный форум сохранил порядок при desktop → mobile → desktop, после новой публикации и отката. Связанный аккаунт создан штатно на строгом MySQL. Через штатную отправку личного сообщения проверены отдельное уведомление, открытие сообщения и отказ доступа из другого аккаунта. |
| UAT-60 | PASS | У ограниченного администратора MyBB отсутствуют кнопки публикации, загрузки и инициализации Studio. Запросы с действительным CSRF к публикации, созданию ресурса и инициализации возвращают прикладной код 403. |

Итог доступных прогонов: **60 PASS, 0 FAIL, 0 PARTIAL, 0 NOT_RUN, 0 BLOCKED_ENVIRONMENT**. Статус доступной приёмки — **OWNER_ACCEPTANCE_PENDING**. Проверки прежних данных WARP, исходного `2031230.svg`, реального сетевого хранилища и боевого nginx → Apache остаются в плане ручной приёмки владельцем.

В прогонах обновления 0.49.41 и 0.49.42 выявлен отказ подготовки схемы при закешированном манифесте без подписей новых настроек. Установщик получает безопасные значения по умолчанию для этих подписей. После исправления оба исторических маршрута включились через ACP и подготовили схему.

[Контрольные снимки стенда](evidence/uat-recovery-01).

Автоматический набор `tests/atf-studio-recovery-07.php` выполнен на PHP 8.1.34 и 8.5.12 в обычном режиме и `trusted-authoring`. Проверки опубликованного форума Chromium на 320, 390, 834 и 1440 px подтвердили отсутствие горизонтальной прокрутки. Кандидат 0.49.43 использует существующие миграции, схему D11 и действующий реестр выдачи. Добавлена настройка ACP с ручным режимом по умолчанию, новые таблицы не требуются.

### ATF-LIFECYCLE-FIX-01 · ATF 0.49.44

На исторической установке MyBB 1.8.41 с префиксом `mybb_`, MySQL 8.0.46 strict и PHP 8.5.12 версия после PR #1363 вернула `ATF_TEMPLATE_STORAGE_NOT_TRANSACTIONAL` при восстановлении `index` для `sid=1`. Таблицы MyBB и существующая таблица владения могли использовать MyISAM. Неполный ответ метаданных также воспроизвёл ту же ошибку на трёх InnoDB-таблицах. Для второго случая тестовая обёртка драйвера возвращала пустой ответ или отказ на запрос к `information_schema`. Остальные запросы выполнялись тем же реальным MyBB-подключением.

- На MyISAM всех трёх таблиц, отдельно MyISAM таблицы владения, отдельно MyISAM обеих таблиц MyBB и при смешанных движках ACP останавливает включение и отключение до изменений шаблонов. Сообщение перечисляет проблемные таблицы и их движки. На свежей схеме при сессионном значении `default_storage_engine=MyISAM` новая таблица владения создана в InnoDB.
- На PHP 8.5.12 и 8.1.34 проверка подтвердил три InnoDB-таблицы через `SHOW TABLE STATUS`, когда основной запрос метаданных был недоступен. Если оба источника данных недоступны, тело транзакции не запускается.
- После проверки восстановления копии из трёх таблиц выполнена конвертация через ACP. Версии шаблонов, значения dateline и хеши записей владения совпали. Запрос со старым отпечатком плана и запрос с неправильным CSRF отклонены.
- Смоделирован обрыв перед второй транзакцией отключения. После одного восстановленного шаблона ATF оставался включённым. Повторный штатный запрос восстановил остальные записи, выключил аддон и сохранил пользовательский `index` с прежним ID, датой и содержимым. Затем аддон снова включился, задача `af_atf_operations` сохранила ID и обработала SVG на PHP 8.1.34. Прежний публичный build и редакционные данные Studio остались доступны.

- При выключенном ATF запланированная задача сохранила отложенную операцию в очереди. Попытка включения с MyISAM в таблице владения сохранила признак отключения. После подготовки из той же страницы ACP ATF включился, штатная задача на PHP 8.1.34 завершила ту же операцию. Проверены совпадение ID, содержимого опубликованного CSS и снимков пользовательских предпочтений.

Статус стенда — **OWNER_ACCEPTANCE_PENDING**. На WARP сначала проверьте движки и резервную копию, затем повторите исходное действие. [Порядок обновления](README.md#восстановление-жизненного-цикла-в-atf-04944).

### ATF-LIFECYCLE-FIX-01 · автоматическая подготовка в ATF 0.49.45

База `02fb1380` включает PR #1367. В 0.49.44 диагностика находила MyISAM, но прерывала штатное действие и требовала отдельной конвертации владельцем. В 0.49.45 действия установки, включения, обновления и отключения подготавливают только `templates`, `templatesets` и таблицу владения ATF. ACP предупреждает о резервной копии. Отдельная страница показывает текущие движки. Кнопка **Обновить ATF** запускает обновление активной установки сразу после замены файлов. Проверка прав и InnoDB предшествует DDL. Существующий lock жизненного цикла охватывает подготовку и исходное действие. Каждая конвертация подтверждается отдельно, затем применяются прежние транзакционные правила владения. Для существующих языковых файлов добавлены запасные сообщения на первый запрос после обновления.

Проверено на раздельных локальных установках MyBB 1.8.41, MySQL 8.0.46 с `STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. ACP использовал PHP 8.5.12 и PHP 8.1.34, включая запуск задачи на PHP 8.1.34.

| Сценарий | Результат |
| --- | --- |
| Чистая установка MyISAM и InnoDB с префиксом `af45_` | Включение через ACP и открытие библиотеки. Три целевые таблицы на InnoDB. |
| Обновление активных 0.49.43 и 0.49.44 с тремя MyISAM | В обеих версиях воспроизведён отказ отключения. После замены файлов обычное обновление ACP прошло дважды. Движки остальных таблиц совпали. Сверены контрольные суммы шаблонов, набора шаблонов, истории владения, ревизий Studio, ресурсов, публикаций, предпочтений и настроек AdvancedMenu и FastNews. Сохранены индексы, collation и AUTO_INCREMENT, включая `900001` у `mybb_templates`. |
| Смешанные движки, InnoDB и повтор включения | ACP подготовил только MyISAM. После цикла отключения и включения пользовательский `index` совпал по ID, дате и SHA-256. |
| Нет ALTER у одной целевой таблицы | ACP указал `mybb_templatesets=MyISAM` и отсутствующее право. Все три движка, строки шаблонов и история совпали, ATF остался включён. Отдельный положительный прогон прошёл с правами из активной роли MySQL. |
| Частичный сбой DDL | MySQL 1075 на последнем наборе шаблонов с составным MyISAM-ключом AUTO_INCREMENT. Две успешные конвертации сохранились. После исправления тестового индекса то же действие завершило оставшуюся конвертацию и отключение. |
| Прерванное восстановление, реактивация и очередь | Тестовая остановка перед второй транзакцией. Повтор отключения через ACP завершился, повторное включение прошло. Готовность Studio подтвердила чтение очереди, ID задачи сохранился. На PHP 8.1.34 штатный `task.php` перевёл поставленную через ACP SVG-операцию в `done`. |

WARP остаётся на ручной приёмке владельцем. [Порядок обновления](README.md#обновление-и-восстановление-жизненного-цикла-в-atf-04945).

## ATF-TS-UAT-RECOVERY-02

Ветка `atf-ts-uat-recovery-02` основана на `56af7fe6`, версия ATF 0.49.46. SVG 1.0–2 проходит через общую проверку исходника, санитайзер и проверку производной в очереди и при импорте переносимого пакета. Базовые лимиты размера, дерева, фильтров и ссылок сохранены. Карточка SVG показывает текущую ревизию, приём файла, вставку исходника и результат проверки. Мастер миграции запускает штатную задачу и повторно получает Dry Run, а сервер проверяет heartbeat при записи.

Оригинал `2031230.svg` получен от владельца. SHA-256 `d1ee6d7719e63c83df92c223f84599c05e657c10adc4b95fc9540e1414dc4280`, размер 56 596 байт. При разборе на ATF 0.49.45 PHP 8.1.34 и PHP 8.5.12 успешно удалили внешний DOCTYPE и метаданные, затем строгая проверка исходника вернула `atf.svg_attribute` для `svg@version`. Кандидат прошёл исходную и повторную проверку через общий санитайзер на обеих версиях PHP. Сохранены `viewBox 0 0 1280 1280`, 195 контуров и 197 элементов. SHA-256 результата санитайзера `25a9c6b9c45e6963e3c72febc047ca8cbbfa7f4df1fc7b481ae619079715b3b6`.

На отдельной установке MyBB 1.8.41 и MySQL 8.0.46 проверены ACP на PHP 8.5.12 и штатная задача `task.php` на PHP 8.1.34. На 0.49.45 загрузка оригинала дошла до фоновой проверки, где была отклонена. На 0.49.46 та же загрузка стала ресурсом 53 и ревизией 53 с SHA-256 производной `e2a7aa379b11868098ca4d42e27d27bb77fe2b23c42d6ea408701e3f4b91ecff`. Браузер отобразил производную в карточке и на форуме после выбора опубликованной Готики. Опубликованное поколение 1 закрепило сборку 3 и ресурсную ревизию 53. Развёртывание Trusted Preview для этого прогона не подтверждалось.

| Проверки | Результат на установленном стенде |
| --- | --- |
| SVG-01–06 | Оригинал и четыре статических образца прошли очередь. У варианта без `viewBox` восстановлено соотношение 96×16 из `1in` и `12pt`. Проверены метаданные Inkscape, трансформация, обводка, градиент, маска и локальный XLink. Декларация внешней сущности во внутреннем подмножестве отклонена при нормализации. |
| SVG-07–10, UI-01–03 | Старая проверенная версия оставалась видимой при проверке, отказе и повторной попытке. Вставка исходника использовала MyBB CodeMirror. Ручная замена сохранила новую ревизию, автоматическая замена обновила ту же карточку после завершения очереди. |
| MIG-01–05 | Штатный запуск из мастера записал heartbeat при нуле ранее завершённых операций. Возраст подтверждения смоделирован на стенде как 301 секунда. POST отклонён до первой записи журнала. После нового запуска понадобилось новое подтверждение, затем M1–M4 завершились и зарегистрировали шесть встроенных семейств. POST запуска без CSRF получил 403. |
| RUN-01–03 | Проверенная производная использована в композиции Готики. Сборка принята и опубликована, семейство доступно в пользовательском выборе, запрос сохранения вернул 200. Форум выдал HTML со ссылкой на проверенную производную при выключенном Trusted JS. |
| Жизненный цикл ATF | На установленной копии обновление через ACP перевело `templates` и `templatesets` с MyISAM на InnoDB. После отключения и повторного включения сохранились активный снимок, количество ревизий и включённая задача MyBB. |

[Карточка исходной ревизии](reports/atf-ts-uat-recovery-02/svg-resource-card.png) · [Редактор исходника](reports/atf-ts-uat-recovery-02/svg-resource-source.png).

D11 проверен через экспорт, загрузку, инспекцию и установку самостоятельного пакета со статическим SVG на стенде. Операции 10–13 завершились. Сохранённая производная оригинала отдельно прошла ту же проверку медиа при импорте на PHP 8.1.34. Сравнение геометрии теперь учитывает сериализацию целых координат `viewBox` в JSON и отклоняет изменённые координаты. Разрешённый Expert CSS сохранён через ACP при ненастроенном Trusted Preview.

Публичный запрос производной из HTML форума вернул HTTP 200 с `Content-Type: image/svg+xml` и тем же SHA-256 `e2a7aa379b11868098ca4d42e27d27bb77fe2b23c42d6ea408701e3f4b91ecff`. Стенд использовал локальную копию с входом через ACP. WARP оставлен без изменений.

## ATF-TS-D09-COMPLETE-01 · ATF 0.49.47

Решение D-09.1 вводит встроенный предпросмотр JavaScript на действующей установке MyBB. ACP сверяет разрешения и версию черновика, читает исходник из закрытого хранилища и передаёт sandbox только проверенные вызовы Visual API. Сборка, принятие, выдача доверия и публикация выполняются отдельными действиями. Runtime выдаёт разрешённый модуль активной публикации и повторно проверяет доверие при запросе файла.

Проверки выполнены на двух локальных установках MyBB 1.8.41 с MySQL 8.0.46 в строгом режиме. ACP и форум работали на PHP 8.5.12, штатная задача MyBB на PHP 8.1.34. Браузер Chromium 156. Ветка синхронизирована с `main` на `2d807c62`.

| Проверка | Статус | Фактический результат |
| --- | --- | --- |
| Редактор и Preview | PASS | Файл `.js` открылся в CodeMirror, сохранение изменило SHA-256. Браузер запустил анимацию карточки и показал вывод модуля. Измерены фактические ширины iframe 320, 390, 834 и 1440 px. Прошли остановка, повторный запуск, тестовый модуль и диагностика недоступной операции на строке 1. Проверены главная в двух вариантах, список тем, тема, профиль, навигация и модальное окно. |
| Опубликованный JavaScript | PASS | Снимок 16 собран очередью PHP 8.1, принят в ACP и опубликован после отдельной выдачи доверия. Chromium запустил визуальный эффект на форуме и подавил его при reduced motion. Подмена ревизии и SHA-256, неопубликованный модуль и отозванный модуль получили HTTP 404. Safe Mode отключил выдачу. Откат вернул ранее принятую публикацию. |
| Изоляция и разрешения | PASS на синтетических данных | Chromium подтвердил непрозрачный origin и блокировку чтения родительского DOM, cookie, localStorage и sessionStorage. Запрос синтетического изображения блокировался CSP до достижения сервера. Попытка верхнеуровневой навигации и открытия окна не удалась. Кадр не получил исходник или ключ CSRF. Сообщения с неверными окном, каналом, версией, типом или формой отклонены. Сервер отклонил запрос без CSRF и устаревший черновик. Гость не получил редактор, а запросы записи от гостя и обычного пользователя не изменили черновик. ACP-администратор без прав JavaScript и Security получил 403 для сохранения, JavaScript Preview, выдачи и отзыва доверия. |
| Установка, хранение и перенос | PASS | Чистая установка InnoDB, обновление 0.49.46 с таблицами MyISAM, повторная активация и сохранение задачи MyBB. На чистом стенде Preview доступен, публичное исполнение выключено. Локальное файловое хранилище прошло проверку и чтение точного JS за пределами веб-корня. Перенос D11 на второй форум, восстановление приватного черновика и откат истории сохранили SHA-256. Перенос и восстановление выдали новые идентификаторы версий без доверия. |
| Регрессия Studio | PARTIAL | Повторно пройдены миграция M1–M4, пользовательский выбор Готики, публикация и откат, чтение и исполнение очереди, AdvancedMenu, переключение связанных аккаунтов и уведомление о личном сообщении. Управляемый Preview продолжал работать при выключенном JavaScript Preview. Исходный `2031230.svg` прошёл SVG-инспектор на PHP 8.1 и 8.5. Форум вернул производную оригинала с HTTP 200 и ожидаемым SHA-256. Набор RECOVERY-07/08 и COMPLETE-12 запущен на обеих версиях PHP. |
| Полная историческая матрица COMPLETE-00–16 и UAT-RECOVERY-01/02 | NOT_RUN | Адресные результаты указаны выше. Полный повтор всех исторических строк на новом кандидате требует отдельного прогона. |

Предпросмотр поддерживает команды `ATFVisual.effect` и `ATFVisual.log` с литеральными аргументами. Доверенный публичный код исполняется с полномочиями страницы форума. [Порядок обновления и инструкция администратора](ATF_MANUAL_ACCEPTANCE_PLAN.md#9-d-091--предпросмотр-и-публикация-javascript).

[Встроенный Preview на 834 px](reports/atf-ts-d09-complete-01/javascript-preview.png) · [Активная публикация и отзыв доверия](reports/atf-ts-d09-complete-01/trusted-publication.png).
