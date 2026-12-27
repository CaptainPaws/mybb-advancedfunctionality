# ROADMAP AdvancedFunctionality

Актуализация очереди 2026-12-26 (сверка main [0cb20032](https://github.com/CaptainPaws/mybb-advancedfunctionality/commit/0cb20032cbb1b62d06747ecef07ed72ca9841c11)); исторический срез исходников 2026-12-19: [42065223](https://github.com/CaptainPaws/mybb-advancedfunctionality/commit/4206522321736e5b2433686517d040889628b7e7). MyBB 1.8.41 / PHP 8.5.12 / MySQL 8.0.46, workers — их фактическая версия PHP (возможен 8.1).

## Автономная работа

- [AGENTS.md](../AGENTS.md) обязателен. Начать с [MODULES](MODULES.md) → README и INTEGRATIONS целевого аддона, затем только необходимые контракты и исходники. Не читать всю историю.
- Статусы: PENDING, IN_PROGRESS, IMPLEMENTED (исходники), AWAITING_MANUAL_ACCEPTANCE, ACCEPTED (только подтверждение владельца), BLOCKED (причина). DECISIONS_APPROVED и DOCS_COMPLETE относятся к документационным результатам. Merge не означает acceptance. Задачи ниже не переоткрывают реализованную часть; сначала сверять текущий код.
- Выполнять последовательно dependency-ready задачи. Закончить одну, фиксировать отдельный логический commit и статус/пути/ограничения/ручной сценарий здесь; продолжать следующую без ожидания, если нет обязательного gate. При блокере не обходить его, а выбрать независимую разрешённую задачу. Не объявлять частичную реализацию завершённой. Новые per-task reports не создавать.
- Не изменять MyBB core, чужие схемы, контракты, production flags без разрешения. Только разрешённые AGENTS lightweight integrity checks (git diff --check, точечный php -l изменённых PHP при наличии); никаких авто-тестов, fixtures, БД/HTTP/UI прогона, стендов. Ручная приёмка владельцем.

## ACS — AdvancedCombatSystem

Сверка 26.12: ACS-CMP-02 ([#1350](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1350)), ACS-FOUND-02/R3-02.1 ([#1352](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1352)) и ACS-FOUND-03 ([#1353](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1353)) в main, IMPLEMENTED · installed NOT_VERIFIED. Последующие задачи — по существующей очереди расширения; ручная приёмка после основного функционала, gates сохраняются.

[Описание](addons/advancedcombatsystem/README.md) · [Интеграции](addons/advancedcombatsystem/INTEGRATIONS.md) · [R3](design/acs/ACS_R3_GAMEPLAY_SPECIFICATION.md) · [Pet](design/acs/ACS_R3_PET_INTEGRATION_CONTRACT.md) · [Stage 11 manual matrix](design/acs/ACS_STAGE_11_MANUAL_ACCEPTANCE_CHECKLIST.md). [Исторический план 1–12 и матрица A1.1–95, N1/N2/M1/H1/C1/D1/S1](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/design/acs/ACS_IMPLEMENTATION_ROADMAP.md); [R3 gap analysis](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/design/acs/ACS_R3_GAP_ANALYSIS.md) — до R3-01, не текущий статус.

### Точка остановки

| Этап | Исходники и ограничения |
|---|---|
| 1–3 | Фундамент, сессии/раунды/AP, snapshots, resolver, formula/modifiers/hit/crit/damage/effects реализованы. |
| 4 R2 | Draft/Seal, bounded Gateway, journal, writer/PublishService/Recovery, moderation/native observers/editor/postbit/GM реализованы; installed gate не подтверждён. По отчётам publication_enabled=false, включение только после подтверждения владельца; неизвестный pid — quarantine, no reroll. |
| 5–9 | Статусы, реакции, inventory/custody, summons, spatial/cover/awareness, prepared/advanced abilities реализованы для исторических правил; R3 меняет часть семантики. |
| 10–11 | Исход/архив/добыча/награды/статистика, GM/Builder/Postbit/notifications/ACP/frontend и последующие UX/hotfix реализованы; полная ручная приёмка не подтверждена. |
| R3-00.1–00.3 | Анализ, версия acs.gameplay.r3.v1, acs.pet-integration.v1; нормы не означают готовый runtime. |
| R3-01.1–01.5 | KB base_ep и B2/typed math modifiers, CS calc/строка и read-only energy DTO реализованы; base.v1 или B2.v1. |
| R3-TESTPACK-EP-01, R3-EQUIPMENT-01 | Кольцо/амулет/клинок, shadow beast pin fix, 7 armor/оружейные/ring_1/ring_2/amulet/artifact, legacy accessory_1/2 и CAS замены. |
| Ручная частичная проверка 06.12.2026 (подтверждение владельца) | Теневой зверь добавился без ошибки и ожидал следующего раунда; три EP-предмета (кольцо энергии, амулет накопления, клинок концентрации), надевание и снятие сработали. Не подтверждены публикация боя, полная матрица и новая сетка два кольца + амулет. |
| R3 combat EP | EntityService::prepare сохраняет только resources.hp, CS energy read-only; эликсир WAITING_FOR_R3_EP_RESOURCE. |
| 12 | Не завершён; installed интеграция в целом INSTALLED_NOT_VERIFIED. |

ACS-FOUND-02 — IMPLEMENTED · installed NOT_VERIFIED. [Контракт и границы владельцев](contracts/ACS_INTENT_EVENT_CONTRACT.md).

ACS-FOUND-03 — IMPLEMENTED · installed NOT_VERIFIED. [Правила эпизода и управляемая миграция](contracts/ACS_EPISODE_RULESET_CONTRACT.md).

ACS-CHK-01 — IMPLEMENTED · installed NOT_VERIFIED. [Политика небоевых проверок](contracts/ACS_CHECK_POLICY_CONTRACT.md).

ACS-GAMEPLAY-CORE-02 — [матрица исходников и зависимостей](design/acs/ACS_EXTENSION_ROADMAP.md#acs-gameplay-core-02). Balance debit/refund/lookup доступны через владельческий журнал. Небоевая публикация ожидает адаптации Gateway и Recovery.

ACS-GAMEPLAY-CORE-03 — [актуальная матрица](design/acs/ACS_EXTENSION_ROADMAP.md#acs-gameplay-core-03). Небоевые действия проходят Stage 4 без искусственного хода. В исходниках подключены авторизованные внешние расходы и выдача Inventory, R3-старт засады, custody и эликсир +30 EP. Установленная приёмка и production допуск учитываются отдельно.

ACS-MIGRATION-033-NOWDOC — IMPLEMENTED · AWAITING_MANUAL_ACCEPTANCE. Исправлен сбой активации `ACS_MIGRATION_DECLARATION_UNSUPPORTED` в фазе `migration_registry` (WARP error ID `540eaf581987800bc610cee2f60b0187`). Семь деклараций `033_turnless_publication` переведены в Nowdoc с сохранением версии, SQL и порядка шагов. `php -l` и изолированное чтение реестра 001–033 прошли без подключения к БД и выполнения SQL.

Формат меняет checksum файла 033. Прежний реестр отклонял 033 до выполнения шагов и создания её строки в журнале. При отсутствии строки 033 штатная миграция использует новый checksum. Для завершённой строки с прежним checksum действующая проверка требует корректной схемы и фиксирует `ACS_MIGRATION_CHECKSUM_DRIFT`. Для незавершённой строки с прежним checksum сохраняется блокировка `ACS_MIGRATION_PENDING_CHECKSUM_MISMATCH`. 27.12.2026 владелец WARP подтвердил успешную штатную реактивацию ACS после исправления. Сценарий устранения блокировки активации подтверждён владельцем; состояние схемы/журнала и полная установленная приёмка Gameplay Core остаются отдельно NOT_VERIFIED. Production gates сохранены.

**ACS-CHARACTER-DEVELOPMENT-01 — PARTIAL, установленная приёмка NOT_VERIFIED.** Реализованы заявка на смену специализации с историей, выдача и покупка компетенций, магазинные ранги талантов, назначение и сброс слотов, приостановка эффектов при потере требований и подключение подтверждённых свойств к снимкам. Открыты внешние источники компетенций, возврат за отозванные ранги, оставшиеся потребители возможностей талантов и часть интерфейса дерева. SQL-миграций нет. Допуски публикации и R3 сохранены. После сверки — ACS-CYBERNETICS-01 (IMP-01–06). [Результаты этапов CD-A–H](design/acs/ACS_EXTENSION_ROADMAP.md#acs-character-development-01--развитие-персонажей)

**ACS-CYBERNETICS-01 — PARTIAL, установленная приёмка NOT_VERIFIED.** IMP-03 реализована в исходниках. В IMP-01/02/04/05/06 подключены покупка через Shop и Balance, Inventory-экземпляры, наследуемая анатомия, подтверждённые процедуры для собственного персонажа, свойства активных имплантов, нагрузка и частные панели. Настраиваются категории, позиции, три вклада нагрузки, базовая вместимость и коэффициенты характеристик, предел разрешённой перегрузки, процедуры и критические числовые модификаторы. Открыты процедуры с NPC и согласием другого пациента, боевые и временные последствия, специализированные настройки ACP и схема тела. Inventory при install/activate добавляет `af_advinv_implants`. Миграции ACS и production gates сохранены. После сверки — ACS-R3-COMBAT-01. [Этапы CYB-A–I](design/acs/ACS_EXTENSION_ROADMAP.md#acs-cybernetics-01--комплексная-система-имплантов)

**ACS-R3-COMBAT-01 — PARTIAL, установленная приёмка NOT_VERIFIED.** Добавлены отдых с сессионной квотой, сравнение версий статусов, завершение боевых эффектов, уточнённый перехват, ограниченная контратака и сюжетное добивание. Расширены статусные последствия проверок и публикация владельческих процедур имплантов. Производственный допуск R3 остаётся закрыт, очередь R3-07/08 сохранена. Изменений SQL-схемы и истории миграций нет. После сверки — AdvancedPets и ACS-R3-07.1–07.3. [Итоги R3-A–I](design/acs/ACS_EXTENSION_ROADMAP.md#acs-r3-combat-01) · [Ручная матрица](design/acs/ACS_STAGE_11_MANUAL_ACCEPTANCE_CHECKLIST.md#acs-r3-combat-01)

### Оставшаяся очередь ACS

| ID / статус | Зависимости | Зона / критерий завершения (ручная проверка владельцем) |
|---|---|---|
| ACS-R3-EQUIPMENT-01-MANUAL AWAITING_MANUAL_ACCEPTANCE | R3-EQUIPMENT-01 реализована | Владелец проверяет два кольца + амулет одновременно, независимые EP-вклады, снятие и CAS замены, legacy позиции/резерв ACS. Не повторять реализацию сетки. |
| ACS-R3-02.1 IMPLEMENTED · installed NOT_VERIFIED | 01.5 | ACS Domain/Application/Infrastructure: pin policy R3 на сессии/encounter/snapshot/Seal/receipt, fail closed unknown version; legacy active/history сохранить. Проверка новой и старой сессий. |
| ACS-R3-02.2 PARTIAL · installed NOT_VERIFIED | 02.1 | Clock/round/roster: 3 AP на персонажа с GM config; 1 AP постоянного питомца; однократный refresh, остаток сгорает, attack/equipment 1 AP, pause/skip/rejoin без refill. Индивидуальные обязательства подготовки и старт засады реализованы; постоянный питомец допускается в N+1 с 1 AP в R3 Classic. Открыта типизированная привязка питомца к боевым расходникам. |
| ACS-R3-02.3 PARTIAL · installed NOT_VERIFIED | 02.1, 01.5 | CS adapter→EntityService/CapabilityValidator/persistence: pin energy.ep_max и provenance, current ep отдельно в ACS; полный EP однократно в начале новой сессии, остаток между боями, recovery и повторный вход без пополнения; old snapshot без EP не ноль; неверный источник блокирует EP путь. Общий пул зависимого призыва реализован; постоянный питомец подключён к тому же сессионному пулу через подтверждённый лист и живого хозяина в R3 Classic. |
| ACS-R3-02.4 PARTIAL · installed NOT_VERIFIED | 02.1–02.3 | Resolver/Seal/Publish/Recovery: единый EP pool, typed costs/effects, virtual preview, durable commit only, insufficient blocks, miss оплачивается, retry без повторного расхода; no auto regen. `on_prepare`/`on_trigger` работают при старте засады; в R3 Classic оплаты питомца проходят по текущему пулу при действии, подготовке и срабатывании. |
| ACS-R3-02.5 PARTIAL · installed NOT_VERIFIED | 02.4, Equipment 01 | Inventory/equipment: пересчитать эффективный max из подтверждённого комплекта, clamp current при уменьшении, увеличение не лечит, сумка не даёт вклад; один active weapon, кольца независимы; sealed history неизменна. Боевая и свободная смена и переходы custody реализованы. Внешняя потеря доступа блокирует использование неподтверждённого комплекта. |
| ACS-R3-03.1 IMPLEMENTED · installed NOT_VERIFIED | 02.2, 02.4 | Items/Inventory: квота 5 на группу за раунд и 0 AP для разрешённых расходников. Закреплённый эликсир +30 EP восстанавливает общий пул до максимума через подтверждённый расход Inventory. |
| ACS-R3-03.2 PARTIAL · installed NOT_VERIFIED | 02.4, 03.1 | PENDING → PARTIAL. Квота два на сессию и группу, четверть HP/EP, preview, полный отдых GM, CAS и квитанция. Осталось Общий production-допуск R3, приёмка пула и участников. Коммит `79480c54`. |
| ACS-R3-04.1 PARTIAL · installed NOT_VERIFIED | 02.1, 03.1 | PENDING → PARTIAL. Переиспользованы закреплённые стеки, очищение и границы Clock. Политика R3 проходит в Effects. Осталось Специальные фазы и источники вне действующего типизированного конвейера. Коммит `baca3c59`. |
| ACS-R3-04.2 PARTIAL · installed NOT_VERIFIED | 04.1 | PENDING → PARTIAL. Закреплённая метрика заменяет слабый статус новой строкой, сохраняет исходную при равной силе и отклоняет несопоставимые определения. Осталось Проверка полного R3 Seal/Recovery после допуска. Коммит `baca3c59`. |
| ACS-R3-04.3 PARTIAL · installed NOT_VERIFIED | 04.1 | PENDING → PARTIAL. Общий и индивидуальный барьеры сохраняют запас и порядок. Выход цели исключает её из поглощения без копии запаса. Осталось Универсальный барьер из произвольной активной способности и сила барьера вне действующих определений. Коммит `5d4e8c92`. |
| ACS-R3-04.4 PARTIAL · installed NOT_VERIFIED | 04.1, 04.3 | PENDING → PARTIAL. Боевые статусы и барьеры завершаются на границе выхода, исхода или прекращения, включая постоянного питомца. Осталось Долговременный перенос persistent и авторитетный Clock для автономного own_turn после выхода источника. Коммит `5d4e8c92`. |
| ACS-R3-05.1 PARTIAL · installed NOT_VERIFIED | 02.2, 02.4, 04.1 | PENDING → PARTIAL. Повторная проверка текущего контроля и блокирующих статусов внутри Resolver, существующая квота EntityTurn и серверная оплата. Осталось Установленная сверка прав, нескольких фаз и повторного входа при допуске R3. Коммит `5444c508`. |
| ACS-R3-05.2 PARTIAL · installed NOT_VERIFIED | 05.1 | PENDING → PARTIAL. Закреплённый контрудар по нападающему после попадания, плоский урон без крита, отдельный causal roll, расход только EP. Осталось Типизированные дополнительные профили и фазы контратак, финальный допуск. Коммит `5444c508`. |
| ACS-R3-05.3 PARTIAL · installed NOT_VERIFIED | 05.1 | PENDING → PARTIAL. Перехват доступной одиночной повреждающей атаки, защита фактической цели с исходным tape, фильтр открытых связей. Осталось Проверка динамической видимости и Policy Spatial во всех допустимых контекстах. Коммит `5444c508`. |
| ACS-R3-06.1 PARTIAL · installed NOT_VERIFIED | 02.2, 04.4, 05.3 | PENDING → PARTIAL. Сохранены сдача, побег, частичное отступление, плен, возврат, GM-исход и квитанции наград. Добавлены настройки участия и cleanup R3. Отзыв, доступные подтверждённые выходы и итог возвращают постоянного питомца владельцу. Осталось Сценарии с препятствиями и сопротивляющееся пленение требуют отдельной политики. Коммит `5d4e8c92, 5444c508, f032a72f`. |
| ACS-R3-06.2 PARTIAL · installed NOT_VERIFIED | 06.1 | PENDING → PARTIAL. Отдельное действие 1 AP и переход dead через GM, явную настройку и непосредственный контакт. Осталось Полный маршрут публикации на установленном R3 после допуска. Коммит `5444c508, f032a72f`. |
| ACS-R3-07.1 IMPLEMENTED · installed NOT_VERIFIED | 02.1; APETS-01, интеграционная готовность APETS-02–05 | Подключены владелец коллекции, чтение PermanentPetSource, KB arpg_pet и закрепление ссылки Bestiary; экземпляр с ID/UID/progress/version; питомник 0→100% за 8ч, materialize, snack через Inventory receipt; expedition independent, PermanentPetSource read/choices. Не создавать параллельную коллекцию. |
| ACS-R3-07.2 PARTIAL · installed NOT_VERIFIED | 07.1, 02.2, 02.4, APETS-06 | R3 Classic с publication test gate. HP≥50%, резерв Collection↔ACS, вызов за 1 AP хозяина, N+1 и собственные 1 AP и реакция. Зависимый призыв использует AP/EP хозяина. Включение постоянного питомца в общий лимит расходников зависит от типизированного разрешения и Inventory grant. |
| ACS-R3-07.3 PARTIAL · installed NOT_VERIFIED | 07.2, 04.4, 06.1, реализация APETS-07 | Подтверждённый выход закрепляет HP, событие и квитанцию. Оба резерва освобождаются, а N+2 относится только к тому же столкновению. Остаются правила переноса долговременных эффектов и отдельные сценарии ACS-R3-06.1. |
| ACS-R3-08.1 PENDING | 03–07 применимые ветки | Testpack R3: ordinary KB defs, диагностика, owned repair only, idempotent POST/CSRF/preview fingerprint; сохранить цены/ID, EP elixir после 03.1. |
| ACS-R3-08.2 PENDING | 02–08.1 | Builder/GM/ATF/Postbit/Editor: AP/EP/quota/provenance/blocked reason, VIRTUAL vs receipt, audience, pause/roster reload; conditional resources, без самовольного редизайна. |
| ACS-12.1 PENDING | независимая сверка; финал после R3 | Lifecycle/migration resumable upgrade, engine requirements, disable/re-enable, snapshots/registry; без reset или автоматической миграции production. |
| ACS-12.2 PENDING | 12.1, выполненные операции R3 | Статическая целевая сверка permissions/races/recovery/performance, native Gateway/unknown pid, CAS, Inventory/Balance/AAM receipt/capability; исправить доказанные дефекты. |
| ACS-12.3 PENDING | R3, 12.1–12.2 | Владелец проходит Stage 11 + R3 + Stage 4 R2 installed MyBB/DB/Editor/ATF/owner tests вручную, полный бой, lost response/replay/модерация/lifecycle/награды/права. Обновить ledger A1.1–95, явное решение production gate и consumers; UI polish только по утверждённому макету. |

Политики R3-D01–D06 утверждены в [спецификации R3](design/acs/ACS_R3_GAMEPLAY_SPECIFICATION.md). Параметры отдельных определений KB остаются в каталогах. Installed gate и ручная приёмка сохраняются.

### Очередь восстановления ручной приёмки и подтверждения runtime (21.12.2026)

**Сверено с main `6e508a4e` (21.12.2026); статическая инспекция, НЕ установленный прогон.** Старый срез `42065223` и отметки IMPLEMENTED выше не являются подтверждением работоспособности на сервере. Полный Stage 11 checklist всё ещё содержит незаполненные результаты; отдельная частичная проверка 06.12.2026 подтверждает только появление Теневого зверя с ожиданием раунда и использование/equip/unequip трёх EP-предметов. Не известно, какой именно сбой остановил последнюю приёмку: **не приписывать ей незафиксированный FAIL**.

**Подтверждённые текущим исходным кодом границы:**
- `EntityService::prepare()` создаёт `initial_resources` и runtime `resources` только для HP и отвергает непроверенные другие ресурсы; R3 current EP и pin ep_max не реализованы этим путём. Не считать read-only `CharacterSheets` max EP боевым ресурсом.
- `PermanentPetSource.php` содержит только интерфейс read/choices, без штатной коллекции и writer; Теневой зверь testpack — не доказательство готовности постоянных коллекционных питомцев.
- `PublicationTestGate::allowed()` требует explicit test environment, разрешённые UID, origin, enabled ACS+Editor; diagnostic `PublicationDiagnostics` сохраняет `publication_enabled=false`, IC-MYBB-1 BLOCKED и installed NOT_VERIFIED. Реализованные Gateway/Publish/Recovery не равны пройденному native lifecycle.
- `PublicationDiagnostics` отмечает transactional combat.committed outbox, но **нет универсального dispatcher и идемпотентной доставки AAM**; отдельные stats/Balance/loot consumer не переоткрывать без конкретного дефекта.
- Stage 11 checklist D-02 отмечает недостающие controls регистрации/отмены реакций, G-01 — отсутствующую UI-отмену prepared (API существует). Это замечания исходного чеклиста, требующие повторной сверки текущего UI перед реализацией.

| ID / статус | Приоритет | Результат / граница приёмки |
|---|---|---|
| ACS-ACC-00.1 PENDING | P0, независима | Владелец восстанавливает **фактический** журнал незавершённого прогона: дата, deployed SHA, роли, TID/SID/EID, экран/шаг, код ошибки, expected/actual; если следов нет — пометить UNKNOWN, не выдумывать прежнюю ошибку. Внести отдельную запись частичного PASS 06.12, не отмечая весь Stage 11. |
| ACS-ACC-00.2 AWAITING_MANUAL_ACCEPTANCE | P0, после 00.1 | На изолированной копии установленного MyBB/DB/owners пройти A-01–03, B-01–04, C-01–06 и GM/roster/pause/preview/seal с production gate off. Зафиксировать каждый PASS/FAIL/BLOCKED и доказательства; проверить недостающие reaction/prepared controls, 2 rings+amulet и item CAS. Без новых production writes. |
| ACS-ACC-00.3 BLOCKED: installed gate | P0, после 00.2 | Изолированная **test-only** R2-публикация: A-R2-01–06, native newreply/Quick Reply, post before/after INSERT, lost ACK, replay, double submit, moderation/edit/move, rollback и post/HP/AP/receipts. Прежде доказать test origin/UID, native hooks и schema/integrity; при BLOCKED не снимать gate, не вызывать реальные награды. |
| ACS-ACC-00.4 PENDING | P0, после 00.2/00.3 | Зарегистрировать обнаруженные воспроизводимые дефекты отдельно: root cause, путь/строки, severity, ожидаемое/факт, исправление минимальным diff, повторный ручной сценарий. Не заменять диагностику масштабным переписыванием. |
| ACS-ACC-00.5 AWAITING_MANUAL_ACCEPTANCE | P1, после разрешённой публикации | Продолжить Stage 11 D–J, R3 соответствующие ветки только после их runtime-реализации; права, inventory/Balance/CS/AAM, status/reactions, recovery, rewards/loot/stats, archive, mobile. Отдельные gates для позитивной функции и безопасного отказа; нет автоперевода в ACCEPTED. |
| ACS-UX-11.5 PENDING: verify first | P1, после ACC-00.2 | Проверить текущие Builder/GM и API: доступны ли регистрация/отмена реакций и отмена prepared. Если controls по-прежнему отсутствуют, реализовать минимальные permission-aware UI для существующих команд, без нового resolver, раскрытия hidden data и второй формы Editor. |
| ACS-INT-AAM-01 PENDING: аудит | P2, после ACC-00.3 | Проверить действующих потребителей и потребность. При подтверждённой потребности и согласованной квитанции владельца реализовать отдельный idempotent dispatcher для combat.committed → AAM с owner acknowledgement/lookup, bounded retry и защитой от дублей native notifications; не путать с уже реализованными статистикой, выдачей добычи и Balance. |
| ACS-R3-DECISIONS-01 DECISIONS_APPROVED | P0 для соответствующих R3 веток | R3-D01–D06 зафиксированы в [спецификации R3](design/acs/ACS_R3_GAMEPLAY_SPECIFICATION.md); runtime и ручная приёмка отслеживаются в своих задачах. |
| ACS-ACC-FINAL BLOCKED | P0 gate | Только после ACS-12.1–12.3, R3 и закрытых blocking defects: полный ledger Stage 11/R3, отдельное явное решение владельца о production capability, без автоматического включения публикации. |

**Порядок для Codex:** ACC-00.1 (аудит evidence, без объявления PASS) → source-level сверка ACC-00.2/UX-11.5 (без sandbox-прогонов) → независимая ACS-12.1 → R3-02.1/02.2 → реализация R3 по утверждённым R3-D01–D06 → оставшиеся dependency-ready задачи из основной очереди. Ручные ACC-00.2/00.3/00.5 выполняет владелец, Codex не имитирует UI/БД. AFE не является обязательной зависимостью для ACS; не начинать Rust port боевой системы без отдельного решения. Не снимать publication gate и не считать Testpack тестом публикации.

### Расширение ACS Classic и Tactical

ACS-EXT-00.1 фиксирует целевую архитектуру общего PHP-ядра и самостоятельного Classic. Tactical добавляет пространственные вычисления AFE Rust. Scene Panel выделена в отдельное направление с ленивой загрузкой, освобождением ресурсов при закрытии и отдельной ручной приёмкой `showthread`.

[Игровая спецификация](design/acs/ACS_GAMEPLAY_SPECIFICATION.md) · [Спецификация сцен](design/acs/ACS_TACTICAL_SPECIFICATION.md) · [Аудит, задачи, зависимости и решения ARC-01–04](design/acs/ACS_EXTENSION_ROADMAP.md). Очередь расширения дополняет задачи Revision 3, Stage 12 и ручной приёмки выше. [Реестр утверждённых решений 0.4–0.7](design/acs/ACS_ARCHITECTURE_DECISIONS.md). Интеграционные gates и действующая ручная приёмка сохраняются.

**ACS-FOUND-01 — IMPLEMENTED на уровне исходников, installed NOT_VERIFIED.** [Изолированный механический контракт и ручные сценарии](contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md). Допуск к действующему боевому пути остаётся в очереди ручной приёмки.

**ACS-CMP-02 — IMPLEMENTED · installed NOT_VERIFIED.** Первоначальный выбор сохраняется через принятие анкеты. Однократная бесплатная выдача старому персонажу использует типизированную операцию CharacterWorkflow с режимом подтверждения, историей и административной корректировкой. [Контракт и ручная приёмка](contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-cmp-02--стартовые-компетенции).

Исходники ACS-GAMEPLAY-CORE-01 добавляют базовую экономику AP/EP, закрепляемые определения действий и исполнитель поддерживаемых небоевых сценариев. Статусы и открытые границы перечислены в [дорожной карте расширения](design/acs/ACS_EXTENSION_ROADMAP.md#acs-gameplay-core-01). Проверка на установленном форуме отложена. Допуск R3 и публикационные gates сохраняются.

## AdvancedPets — постоянная коллекция

**APETS-COMBAT-02 · PARTIAL.** APETS-01–04 и APETS-06 реализованы в исходниках. APETS-05, 07, 12, 13 частичны. APETS-08–11 и 14 остаются в очереди. ACS-R3-07.1 реализован, ACS-R3-07.2–07.3 и ACS-R3-02.2–02.4 частичны по общему объёму R3. Вызов, admission и возврат связаны в R3 Classic за существующим тестовым допуском. Установленная приёмка NOT_VERIFIED. Производственная публикация закрыта. [Этапы и ограничения](design/acs/ACS_EXTENSION_ROADMAP.md#apets-combat-02) · [Матрица](design/acs/ACS_STAGE_11_MANUAL_ACCEPTANCE_CHECKLIST.md#apets-combat-02)

[Спецификация](addons/advancedpets/README.md) · [Интеграции](addons/advancedpets/INTEGRATIONS.md) · [Roadmap](addons/advancedpets/ROADMAP.md). Самостоятельная очередь по R3-D05 / PET-01. Обычные бои ACS продолжаются независимо от коллекции.

**APETS-COMBAT-01 · PARTIAL.** APETS-01 и APETS-03 реализованы в исходниках. APETS-02, 04–06, 12 и 13 частичны. APETS-07–11 и 14 остаются в очереди. В ACS-R3-07.1 подключена read-only проекция. ACS-R3-07.2/07.3 требуют публикации вызова и возврата. ACS-R3-02.2–02.4 остаются PARTIAL до связывания постоянного питомца с roster, AP, EP и фазами публикации. Установленная приёмка — NOT_VERIFIED. [Этапы](design/acs/ACS_EXTENSION_ROADMAP.md#apets-combat-01) · [Матрица](design/acs/ACS_STAGE_11_MANUAL_ACCEPTANCE_CHECKLIST.md#apets-combat-01)

## AFE — AdvancedGameEngine / Rust

[Описание AGE](addons/advancedgameengine/README.md) · [Интеграции](addons/advancedgameengine/INTEGRATIONS.md) · [действующие решения](afe/AFE_DESIGN_DECISIONS.md) · [исторический полный план](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/afe/AFE_IMPLEMENTATION_ROADMAP.md). Исходники Rust engine/, PHP addon advancedgameengine/, установленный runtime inc/plugins/advancedfunctionality/engine/ — разные объекты.

### Точка остановки

- AFE-1, 2.01–2.06: Rust foundation, JSON protocol v1, Guard, portable, signed release trust/pipeline и renewal реализованы. Dev/production разделены; допуск fail closed.
- [2.07.3](design/afe/AFE_2_07_3_ACCEPTANCE.md): владелец 8 декабря подтвердил offline signed ZIP и First Run PHP→Rust→PHP, ядро 0.1.0, protocol 1, GLIBC 2.28, 66 мс, Disabled.
- [2.08](design/afe/AFE_2_08_ACCEPTANCE.md): 12/12 основных сценариев ACP management, Portable/Disabled, удаление и reinstall, 59 мс. Это не acceptance online/rollback/maintenance.
- [2.09](design/afe/AFE_2_09_IMPLEMENTATION.md): updater/rollback, journal SWITCH_PENDING/DIAGNOSTIC, discovery, PHP overlay реализованы. **Infrastructure Ready NOT_VERIFIED**: нужна вторая подходящая signed version, online/offline update, rollback, interrupt, negative checks, trust/cron, сохранность installed runtime. Release v0.1.0 по отчёту draft, публикация/ключи — владелец, серверное состояние не проверялось.

### AFE Foundation

Общий протокол, Dispatcher, ACL/Guard, Trust, admission, поставка и Service. [Профиль Service и AFE-D10](afe/AFE_DESIGN_DECISIONS.md#afe-d10--краткоживущий-допуск-service) задают исходные лимиты и экономное продление. Service-code можно готовить изолированно; установленная эксплуатация зависит от Infrastructure Ready, совместимого подписанного релиза, Guard и проверки владельца.

| ID / статус | Зависимости | Зона и критерий завершения |
|---|---|---|
| AFE-2.09A BLOCKED: второй подходящий кандидат не найден | 2.09 code IMPLEMENTED | Поиск 20.12.2026: GitHub Releases содержит только draft v0.1.0 (manifest.json, manifest.sig, payload.tar.gz, PHP ZIP), Actions artifacts — только signed-production-47889359376-1 (тот же f3d9bc9). Второй подходящей подписанной версии не обнаружено; приватные локальные ZIP владельца не проверены. В первую очередь проверить наличие такой версии у владельца либо согласовать выпуск новой через существующий production pipeline. Не реализовывать повторно updater/rollback. До установки проверить manifest/signature/trust/ABI/version. |
| AFE-2.09B BLOCKED: signed release + owner | 2.09A | Владелец подтверждает вторую подходящую подписанную version, trust metadata, offline/online update, interrupted resume/rollback/negative, cron discovery, PHP deploy с сохранением runtime. Только затем Infrastructure Ready. |
| AFE-2.10.1 PENDING | AFE-SPATIAL-05 для последовательности интеграции; 2.09B для установленной работы | Общий Dispatcher, HTTP поверх Unix socket, bounded JSON, UID/ACL, health/readiness, рабочий пул, очередь, дедлайны и drain по профилю Service. Изолированный код допустим до 2.09B; без новой production-службы. |
| AFE-2.10.2 PENDING | 2.10.1 | Реализовать admission по AFE-D10, отказ при истечении и отзыве, управляемый drain и диагностику. Отдельно проверить версию, расхождение идентичности и потерю координатора. |
| AFE-2.11.1 PENDING | 2.10.1–2.10.2, 2.08 | AGE Service Transport использует общий DTO и Dispatcher, проверяет экземпляр, релиз и допуск. Сохранять bounded timeout и различие unknown/skipped; без тихого fallback. |
| AFE-2.11.2 PENDING | 2.11.1 | Координатор и один триггер, независимый от посещаемости. Продление по AFE-D10 без запуска нового Rust-процесса, лишнего bootstrap, полной проверки файлов, SQL/HTTP и бесконечных логов при каждом heartbeat. |
| AFE-2.12.1 BLOCKED: host profile | 2.09B, 2.10–2.11; подтверждение профиля хоста | Согласовать user/system systemd для одного непривилегированного site UID без новых пользователей. Профиль Service задаёт лимиты вычислений, схема управления хостом остаётся открытой. |
| AFE-2.12.2 PENDING | 2.12.1 | Штатные stop/drain/restart/rollback, сверка активного релиза и допуска после рестарта, ручная проверка перезагрузки. |

### AFE Spatial

[Архитектура и контракт ACS ↔ AFE](afe/AFE_SPATIAL_ARCHITECTURE.md). ACS-SPATIAL-01 владеет совместным DTO/версией, AGE и Rust владеют регистрацией, транспортом и пространственным расчётом. ACS-SPATIAL-02 владеет PHP-адаптером потребителя и применением результата. Критерии ниже относятся к будущей приёмке; установленные результаты остаются неподтверждёнными.

| ID / статус | Зависимости | Зона и критерий завершения |
|---|---|---|
| AFE-SPATIAL-00.1 DOCS_COMPLETE | ACS-EXT-00.2 | Архитектура, профиль и синхронизация очередей зафиксированы. |
| AFE-SPATIAL-01 PENDING | ACS-SPATIAL-01 | Расширить существующий registry/Dispatcher для версии capability, валидации и типизированных отказов. Диагностика сохраняет совместимость. В изоляции сверить неизвестный контракт и принятую версию. |
| AFE-SPATIAL-02 PENDING | ACS-SPATIAL-01 | Изолированный Rust-модуль квадратной сетки: координаты, примитивы, дистанции. Вручную сверить границы и детерминированный результат по одобренному контракту. |
| AFE-SPATIAL-03 PENDING | AFE-SPATIAL-02 | Стены, препятствия, пересечения и проходимость. Сверить закрытый переход, границы клеток и некорректную геометрию. |
| AFE-SPATIAL-04 PENDING | AFE-SPATIAL-03 | Базовый маршрут и пространственные ограничения. Проверить достижимую и недостижимую цели, границы маршрута и воспроизводимость. Стоимость игровой диагонали требует утверждённой политики. |
| AFE-SPATIAL-05 PENDING | AFE-SPATIAL-01, AFE-SPATIAL-04, 2.08 | Подключить через существующий bounded Portable stdin/stdout. Точечно расширить diagnostic-only protocol/transport, подтвердить договор о размере и времени, версию, timeout и корректный отказ. Без производственного fallback. |
| AFE-SPATIAL-06 PENDING | AFE-SPATIAL-05 | Расширить диагностику лимитов геометрии, маршрута, времени и памяти. Установленный профиль очереди, конкурентности, простоя и renewal измерять после готовности 2.17.1, на принятом окружении. |
| AFE-2.17.1 PENDING | AFE-SPATIAL-05, 2.10–2.11; 2.12 для установленного Service | Подключить первый модуль ACS Spatial Engine к Service Transport через общий Dispatcher. Сверить Portable/Service на одинаковом запросе, результаты, ограничения и ошибки. ACS-интеграция следует ACS-SPATIAL-02. |
| AFE-SPATIAL-07 PENDING | AFE-SPATIAL-04; каталог правил местности для зависимых случаев | Геометрический вклад местности и области воздействия. ACS-TAC-03/04 применяют стоимость и эффекты в PHP. Сверить область и маршрут на одних входах. |
| AFE-SPATIAL-08 PENDING | AFE-SPATIAL-07 | Геометрия линии видимости и укрытия; ACS-TAC-05 проецирует разрешённые данные. Сверить закрытие прохода и разделение видимости и линии действия. |
| AFE-SPATIAL-09 PENDING | AFE-SPATIAL-08 | Гексы и свободные координаты через расширение контракта, отдельно от абстрактного Classic. Сверить сохранность квадратного представления и обработку неизвестной версии. |
| AFE-SPATIAL-10 PENDING | AFE-SPATIAL-08; политика взаимодействия высот | Настраиваемые абстрактные уровни и геометрия высоты для ACS-TAC-09. Сверить разрешённые маршруты и взаимодействие уровней. |
| AFE-SPATIAL-11 PENDING | AFE-SPATIAL-08 | Геометрические условия освещения для ACS-TAC-06. Сверить изменение видимости при смене света, отрисовку выполняет клиент. |
| AFE-2.17.2 PENDING: установленная приёмка после gates | 2.17.1, 2.12, 2.09B; ACS-SPATIAL-02/03 для совместной приёмки | Ручной installed clean install, Guard, signed releases, пара режимов, смена версии, rollback, admission/expiry/drain, очередь и рестарт. Дополнить ACS-ACC-03. Для чистого Spatial отдельная схема AFE не требуется. |

Порядок: ACS-SPATIAL-01 → изолированные AFE-SPATIAL-01–04 → Portable AFE-SPATIAL-05 и проверка контракта → Service Foundation → паритет AFE-2.17.1 → ACS-TAC для установленного Service → ручная приёмка AFE-2.17.2 / ACS-ACC-03. Изолированные PHP-адаптеры, контрактные и диагностические сценарии допустимы раньше. Foundation одновременно закрывает 2.09A/B своим порядком. Приёмка не заменяет разрешение production-активации.

### AFE Game Runtime

Постоянные игровые операции, долговременный журнал и recovery, планирование, владельческие адаптеры и дополнительные модули. Очередь развивается по подтверждённой потребности и не блокирует чистые вычисления Spatial. Особые owner writes требуют подтверждённых контрактов.

| ID / статус | Зависимости | Зона и критерий завершения |
|---|---|---|
| AFE-2.13.1 BLOCKED: DB compatibility | 2.09B, 2.05; согласовать MySQL/MariaDB profile | AGE-owned schema/migration ledger, MyBB prefix/connection, несовместимость закрывает writes, resumable без изменения чужих таблиц. |
| AFE-2.13.2 PENDING | 2.13.1 | Repository boundary, schema compatibility upgrade/rollback/partial migration, read-only diagnostic, инструкция owner manual с custom prefix. |
| AFE-2.14.1 PENDING | 2.13, 2.09 | Operation journal, immutable snapshots, lease/fencing token, durable result/recovery; late worker не commit, pure step retry safe. |
| AFE-2.14.2 PENDING | 2.14.1 | Intents/receipts/outbox, bounded MyBB tick, dedupe/ack, crash recovery/drain; инфраструктурная операция, unknown внешние эффекты на сверку. |
| AFE-2.15.1 PENDING | 2.03, 2.14, утверждённый DTO | Владельческие pinned read adapters KB/CS/Inventory/Balance для долговременных операций. Использовать действующий registry и его минимальное расширение AFE-SPATIAL-01. Spatial получает достаточный вход от ACS. |
| AFE-2.15.2 PENDING | 2.15.1 | Owner write intents/receipts только через утверждённые API; без контракта read-only, никаких прямых записей. |
| AFE-2.16.1 PENDING | 2.14–2.15 | Общий lifecycle и сохранение операций Game Runtime: session context, pinned snapshots, pure/persisted result, версионирование. Использовать общий Dispatcher без второй регистрации Spatial. |
| AFE-2.16.2 PENDING | 2.16.1, 2.12 для Service | Lifecycle/restart/resume, version compatibility, readiness gates, ручное сравнение режимов. |

### Пересмотр зависимостей AFE-2.09–2.17

| Этап и статус | Направление | Нужен Spatial | Зависимости и обоснование |
|---|---|---|---|
| 2.09 — код реализован | Foundation | Для установленного lifecycle | Переиспользовать updater и rollback. |
| 2.09A/B — BLOCKED | Foundation | Для installed/production, вне пути изолированной разработки | Нужны второй подписанный релиз и ручная приёмка владельцем. |
| 2.10–2.12 — PENDING; 2.12.1 BLOCKED | Foundation | Для целевого Service | Разработка общего boot/transport/admission возможна изолированно; установленная служба требует 2.09B и подтверждённого профиля хоста. |
| 2.13 — 2.13.1 BLOCKED, 2.13.2 PENDING | Game Runtime | Нет | Совместимость БД остаётся условием постоянного хранения. Вход Spatial передаёт PHP. |
| 2.14 — PENDING | Game Runtime | Нет | Durable journal остаётся условием долговременных операций. Pure вычисление не коммитит состояние. |
| 2.15 — PENDING | Game Runtime | Только общая регистрация capability | Registry переиспользуется в AFE-SPATIAL-01, owner adapters остаются для их потребителей. |
| 2.16 — PENDING | Game Runtime | Общий Dispatcher, проверки и типизированные результаты | Минимальные механизмы принадлежат Foundation и AFE-SPATIAL-01; долговременный lifecycle остаётся в 2.16. |
| 2.17 — реализация PENDING, installed после gates | Spatial | Да | Первый модуль назначен. Service зависит от Portable и Foundation; installed требует 2.09B, 2.12 и совместной приёмки ACS. |

Владение изменениями: AFE Foundation — AGE/протокол/жизненный цикл, Spatial — чистый Rust и общий пространственный контракт, ACS — PHP состояния/публикации/проекций и клиент. Classic, развитие персонажа, GM и закрытая Scene Panel развиваются независимо. AdvancedPets и другие владельцы подключаются только по подтверждённым сценариям.

## ATF / AFN / навигация и уведомления

- ATF Theme Studio: [собственный roadmap](ATFThemeStudio/ATF_IMPLEMENTATION_ROADMAP.md), [progress](ATFThemeStudio/ATF_IMPLEMENTATION_PROGRESS.md), [план приёмки](ATFThemeStudio/ATF_MANUAL_ACCEPTANCE_PLAN.md). COMPLETE-00–16 в main; поставка ATF 0.49.42 по [PR #1351](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1351) — OWNER_ACCEPTANCE_PENDING. Владелец сообщил дефекты на WARP и поставил ATF-TS-UAT-RECOVERY-01 (итоговый merge на дату сверки не обнаружен). Текущие gates Runtime, Legacy, Trusted JS, D-05/D-08/D-09/D11 и отдельная приёмка сохраняются. Не считать стендовый PASS подтверждением WARP. VF: Gothic, Grimdark, Fantasy, Cyberpunk, Astral, Minimal; [contract](contracts/ATF_VISUAL_FAMILY_CONTRACT.md).
- Advanced FastNews 1.7.6: AFN-06, 07.1–07.4, 08.1–08.3 и последующие исправления шапки реализованы в main (последнее самостоятельное — [PR #1277](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1277)). Открыта установленная приёмка композиции, публикации, новостей, ссылок, лидербордов, прав и адаптива. Не переоткрывать существующие механизмы. [Header composition](contracts/AFN_HEADER_COMPOSITION_CONTRACT.md) · [activity](contracts/AFN_ACTIVITY_STATISTICS_CONTRACT.md).
- AdvancedMenu 1.0.5: AFM-MENU-FIX-01 [PR #1349](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1349), сохранение размещения и порядка, мобильная проекция; установленная приёмка не подтверждена.
- Advanced Alerts and Mentions 1.1.4: исправление регистрации на strict MySQL [коммит 10854323](https://github.com/CaptainPaws/mybb-advancedfunctionality/commit/10854323477929ff6de77614eefe3468987aad5f), сохранение предпочтений существующих участников. Приёмка на WARP отдельно; будущий потребитель ACS событий — ACS-INT-AAM-01 по согласованному контракту.
- AF-CORE-TASKS-01/R1/R2 в main ([#1252](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1252), [#1255](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1255), [#1258](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1258)): семь фоновых задач управляются существующим AF Task Manager, ownership и migration диагностика; AAM task ownership повторно не реализовывать. AF-MNT-00.1 — [#1272](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1272), актуализация AGENTS.md, IMPLEMENTED (документация).

## Развитие существующих аддонов после стабилизации

Очередь согласованных направлений от 26.12.2026. Идентификаторы ниже — направления планирования, не готовые технические спецификации. PENDING не означает, что уже имеющийся функционал отсутствует: перед реализацией сверять исходники и договорённости. Приоритеты рабочие; независимые задачи могут идти параллельно без конфликта по файлам. Не начинать реализацию новых функций в рамках AF-MNT-COMPLETE-01.

| ID / статус | Приоритет / зависимость | Границы и критерий направления |
|---|---|---|
| APF-RECOVERY AWAITING_MANUAL_ACCEPTANCE | P0; в составе AF-MNT-COMPLETE-01 | [AdvancedProfileFields](addons/advancedprofilefields/README.md): устранить необходимость вручную применять/откатывать патчи после включения/повторной активации. Сверить lifecycle Core и APF, фактическое назначение полей, templates/markers/cache, legacy custom templates и владельцев. Повторные enable/disable/enable идемпотентны, пользовательские поля, значения, secondary avatar и интеграции ATF/APUI/AA сохраняются. Ручная ACP/frontend приёмка отдельно. Не запускать все activate/install callbacks вслепую. |
| AA-COMPLETE IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE | P1; AdvancedAppearance 1.8.0. История [AA-COMPLETE-01](#aa-complete-01) сохранена, остаток AA-05 по действующим компонентам закрыт в [AA-COMPLETE-02](#aa-complete-02). |
| AW-UI / ACH-UI — [AW-ACH-UI-01](#aw-ach-ui-01) PENDING | P1; KnowledgeBase, AdvancedWanted, AdvancedCharacters, ATF Visual API | Единый шаблон и единый источник CSS каталога и карточек; KB `character` остаётся владельцем персонажей, AdvancedCharacters — алиас/оболочка, Wanted — владелец заявок. Три маршрута, одинаковый адаптив, независимые фильтры и действия. Сохранить существующую композицию с портретом и градиентом, унифицировать геометрию и подключить обе поверхности к действующим семействам ATF; данные/ACL и контракты сохраняются. |
| [ASB-COMPLETE-01](#asb-complete-01) | P1; ASB, Appearance, ATF, AdvancedEditor, Gallery | Расширение существующей подписи. Статус исходников `IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE`. |
| AR-EXT — [AR-COMPLETE-01](#ar-complete-01) | P2; AdvancedRules, ATF, AdvancedMenu | Два самостоятельных документа, общий renderer, ACP, миграция и ручная приёмка. |

### AR-COMPLETE-01

**IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE.** AdvancedRules 2.0.0, AdaptiveThemeFramework 0.49.49, AdvancedMenu 1.0.6. [Инструкция Update и восстановления](addons/advancedrules/README.md) и [интеграционный контракт](addons/advancedrules/INTEGRATIONS.md).

| Этап | Изменения в исходниках |
|---|---|
| AR-01.A | Rules и FAQ обслуживаются одним аддоном на двух канонических URL. |
| AR-01.B | Два документа, два уровня разделов, постоянные ID, аддитивный импорт. |
| AR-01.C | ACP-вкладки, отдельные формы, сортировка, редактор MyBB и подтверждение удаления. |
| AR-01.D | Черновик и публикация с проверкой ревизии, ACP-предпросмотр, предыдущая публикация. |
| AR-01.E | Общий шаблон, нумерованные правила, раскрываемые ответы FAQ. |
| AR-01.F | Иерархическое оглавление, активный пункт, постоянные и legacy-якоря. |
| AR-01.G | Регистронезависимый поиск по разрешённому содержимому, включая ответы. |
| AR-01.H | Общие ATF Page Shell, семейные рамки, токены и native-адаптеры Studio. |
| AR-01.I | Контейнерный адаптив, мобильное оглавление, локальная прокрутка широкого содержимого. |
| AR-01.J | CUSTOM-ссылки AdvancedMenu и штатное меню MyBB. |
| AR-01.K | Проверки доступа, POST/CSRF, защита рендера и подтверждение каскада в черновике. |
| AR-01.L | Один опубликованный снимок, условная доставка CSS и JS. |
| AR-01.M | Update и диагностика AF, сохранение настроек, шаблонов и данных при отключении. |

Все строки матрицы ожидают ручной приёмки владельцем.

| ID | Сценарий |
|---|---|
| AR-UAT-01 | Update с 1.1.0, категории, исходные тексты, порядок и ID. |
| AR-UAT-02 | Старый URL и оба формата legacy-якорей. |
| AR-UAT-03 | Независимые URL и содержимое правил и FAQ. |
| AR-UAT-04 | Создание, редактирование и перемещение разделов и подразделов. |
| AR-UAT-05 | Создание правила и вопроса, перемещение и порядок. |
| AR-UAT-06 | Изменения черновика до публикации. |
| AR-UAT-07 | Предпросмотр черновика с разрешением ACP и отказ при его отсутствии. |
| AR-UAT-08 | Публикация одного документа при наличии изменений во втором. |
| AR-UAT-09 | Конкурентное редактирование, проверка ревизии и восстановление. |
| AR-UAT-10 | Сохранность публикации и черновика при ошибке записи. |
| AR-UAT-11 | Sticky-оглавление, прокрутка, подсветка и переходы. |
| AR-UAT-12 | Постоянство ссылок после переименования и сортировки. |
| AR-UAT-13 | Несколько раскрытий FAQ и прямой якорь вопроса. |
| AR-UAT-14 | Поиск по заголовкам, описаниям и тексту, включая кириллицу. |
| AR-UAT-15 | Десктоп 1440 px с боковыми панелями. |
| AR-UAT-16 | Планшеты 1024 и 834 px. |
| AR-UAT-17 | Мобильные 390 и 320 px, сворачиваемое оглавление. |
| AR-UAT-18 | Gothic, grimdark, fantasy, cyberpunk, astral и minimal. |
| AR-UAT-19 | Светлая и тёмная схемы, пользовательский акцент. |
| AR-UAT-20 | Работа при отключённых ATF, AdvancedMenu и AdvancedEditor. |
| AR-UAT-21 | ACP ACL, CSRF и попытка подмены документа или ID. |
| AR-UAT-22 | Экранирование legacy HTML, опасных URL и поисковой строки. |
| AR-UAT-23 | Подтверждение удаления категории и подсчёт затронутых записей. |
| AR-UAT-24 | Повторный Update, Disable/Enable, настройки и переопределения тем. |
| AR-UAT-25 | Постоянное число запросов по категориям и контекстные CSS/JS. |
| AR-UAT-26 | Чтение без JavaScript, клавиатурная навигация и длинное содержимое. |

### AW-ACH-UI-01

**IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE.** Пакет основан на `99ad3cb7`. Контрольный срез ТЗ `cda13164` входит в эту историю. AdvancedWanted 1.1.2, AdvancedCharacters 1.0.2, KnowledgeBase 1.0.7, AdaptiveThemeFramework 0.49.48.

| Подэтап | Результат в исходниках |
|---|---|
| AW-ACH-01.A | Сверены маршруты, выдача владельцев, шаблоны, CSS registry, декораторы ATF и native adapters Theme Studio. Разметка размещена в общей presentation-инфраструктуре AF. |
| AW-ACH-01.B | Общий каркас, панель, выдача, карточка, пагинация и состояния. Wanted и KB передают модели после своих проверок доступа. |
| AW-ACH-01.C | Портрет, статус, необязательные сведения и действия используют общие слоты. Подвал выравнивает кнопку «Подробнее» в ряду. |
| AW-ACH-01.D | Оболочку оформляет штатный декоратор ATF. Каталог использует роли `card`, `navigation`, `separator` и зарегистрированные идентификаторы Theme Studio. |
| AW-ACH-01.E | Общий layout доставляется через `af_add_css_once()` при выводе документа каталога. Владельческие таблицы стилей сохраняют оформление деталей и семантику статусов. |
| AW-ACH-01.F | Container queries переключают сетку 3/2/1 и сворачивают дополнительные фильтры. |
| AW-ACH-01.G | Единая GET-форма и штатные AJAX-входы владельцев. KB считает записи после проверки видимости, поддерживает прежние параметры и зависимый вариант. Строки интерфейса генерируются AF для RU/EN. |
| AW-ACH-01.H | Запросы и действия остаются у владельцев. Для публичного KB счётчик и страница собираются за один проход по подходящим записям. Изменений схем и миграций в пакете нет. |

**Обновление.** Развернуть файлы, затем выполнить штатный **Update** в ACP AdvancedFunctionality для включённых аддонов пакета. Механизмы Disable / Enable и сохранённые настройки остаются штатными. Управляемые таблицы стилей сохраняют прежние идентификаторы. Старые MyBB-шаблоны двух KB-листингов сохраняются в базе, а текущую разметку формируют общие PHP-представления. Если тема изменяла структуру этих листингов, её правила нужно сверить с новыми классами после обновления.

| UAT | Ручная проверка | Статус |
|---|---|---|
| AW-ACH-UAT-01 | Паритет `characters.php`, `kb.php?type=character`, `misc.php?action=kb&type=character`. | NOT_RUN |
| AW-ACH-UAT-02 | Активные, зарезервированные, с анкетой и закрытые заявки Wanted. | NOT_RUN |
| AW-ACH-UAT-03 | Длинные данные, пустые поля и отсутствие портрета. | NOT_RUN |
| AW-ACH-UAT-04 | Поиск, фильтры, origin variant, сброс, сортировка, пагинация, Back. | NOT_RUN |
| AW-ACH-UAT-05 | Детали, профиль, бронь, анкета и владельческие действия. | NOT_RUN |
| AW-ACH-UAT-06 | Гость, пользователь, автор, модератор, закрытые записи и штатные проверки доступа. | NOT_RUN |
| AW-ACH-UAT-07 | 1440 px с боковыми панелями и без них. | NOT_RUN |
| AW-ACH-UAT-08 | 834 px, две колонки и перенос фильтров. | NOT_RUN |
| AW-ACH-UAT-09 | 390 и 320 px, одна колонка, клавиатура и переполнение. | NOT_RUN |
| AW-ACH-UAT-10 | Шесть ATF-семейств в разрешённом контексте, реальные рамки, светлая и тёмная схемы, акцент, отключённые ATF и AdvancedCharacters. | NOT_RUN |
| AW-ACH-UAT-11 | ACP Update, повторное обновление, theme overrides и Disable / Enable. | NOT_RUN |
| AW-ACH-UAT-12 | Условная доставка, прочие типы KB, детали, Wanted chips и владельческие интеграции. | NOT_RUN |

[Контракт общей разметки и интеграция KB](addons/knowledgebase/INTEGRATIONS.md#общий-каталог-персонажей-aw-ach-ui-01) · [Визуальный контракт ATF](contracts/ATF_VISUAL_FAMILY_CONTRACT.md#каталоги-персонажей-и-wanted).

## Новые игровые аддоны — Plotter и Chronology

| ID / статус | Состав |
|---|---|
| ACHRON-COMPLETE-01 · IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE | AdvancedChronology 1.0.1 объединяет ACHRON и ACHRON-CHECKER. Один аддон обслуживает хронологию и отдельный Episode Checker. |
| APLOT · PENDING | Будущий отдельный AdvancedPlotter владеет сюжетами, арками, сюжетными событиями и связями с каноническим `episode_id`. Chronology читает разрешённые проекции через контракт v1. |

### ACHRON-COMPLETE-01

[Установка, ограничения и восстановление](addons/advancedchronology/README.md) · [Интеграции](addons/advancedchronology/INTEGRATIONS.md) · [Контракт Plotter](contracts/CHRONOLOGY_PLOTTER_CONTRACT.md)

| Подэтап | Область | Состояние исходников |
|---|---|---|
| ACHRON-01.A | Владение | MyBB, ATFields, KB, CharacterWorkflow, AAS и AAM сохраняют свои источники. Chronology хранит состояние эпизода и журнал. |
| ACHRON-01.B | Маршруты | Один manifest и две самостоятельные страницы. Lifecycle проверяет владельца обоих файлов маршрута. |
| ACHRON-01.C | Хранение | InnoDB, постоянные ID, уникальные TID/PID и ключи операций, версии состояния. |
| ACHRON-01.D | Календарь | Неизменяемые ревизии. Полные даты и диапазоны, неполные и отсутствующие даты старых тем. |
| ACHRON-01.E | AdvancedThreadFields | Стабильные имена полей, нативное сохранение и производная проекция. |
| ACHRON-01.F | Жизненный цикл | Публикация, премодерация, старые темы с предпросмотром, завершение и повторное открытие. |
| ACHRON-01.G | Участники | Проверяемые связи KB, диагностика старых связей, приглашение, принятие, выход, исключение и роли. |
| ACHRON-01.H | Очередь | Fixed, free и GM. Пропуск, пауза, возобновление, изменение порядка и ручной учёт поста вне очереди. |
| ACHRON-01.I | IC/OOC | Классификация PID, выбор типа в поддерживаемых формах и управляемая коррекция. |
| ACHRON-01.J | MyBB и Recovery | Нативные хуки, сериализация, пакетная диагностика ACP и продолжение доказуемой операции из журнала. Недоказуемая история проходит утверждённую ручную сверку. |
| ACHRON-01.K | Хронология | Шкала, фильтры, защищённые варианты, стабильная выборка, пагинация. |
| ACHRON-01.L | Episode Checker | Персональные персонажи, авторизованные сводки, серверная фильтрация и пагинация, штатная ссылка ответа. |
| ACHRON-01.M | AAS | Разрешённые связанные аккаунты и повторная проверка прав текущего зрителя. |
| ACHRON-01.N | AAM и меню | Владелец доставляет по устойчивому ключу. CUSTOM-ссылки в меню и счётчик текущего аккаунта. |
| ACHRON-01.O | Панель темы | Слот ATF, резервный вывод MyBB, команды с POST, CSRF и версией. |
| ACHRON-01.P | AdvancedPlotter | Читающий контракт v1 и условный вызов будущего провайдера. Реализация APLOT остаётся PENDING. |
| ACHRON-01.Q | ACS | Игровые переходы принадлежат Chronology. Боевой runtime ACS не изменён. |
| ACHRON-01.R | ACP | Настройки, игровые разделы, календари, типы, старые темы, фильтруемая диагностика и подтверждение восстановления. |
| ACHRON-01.S | ACL | Форум, тема, пароль, подтверждённая идентичность, текущий зритель, права записи. |
| ACHRON-01.T | Визуальные семейства | Shell, роли рамок, coverage и адаптив. Ручная проверка всех семейств ожидается. |
| ACHRON-01.U | Производительность | Ограниченные выдачи, индексы, пакетное чтение, рендер-зависимый CSS. |
| ACHRON-01.V | Lifecycle | Enable, Update, Disable, Uninstall. Штатный Purge ограничен записями ожидающей регистрации. |
| ACHRON-01.W | Локализация | RU/EN для публичных поверхностей, команд, ACP и уведомлений. |

#### ACHRON-COMPLETE-01-FINAL

PR #1392 поставил AdvancedChronology 1.0.0 со статусом PARTIAL и сверкой пропущенных PID по одному эпизоду. Версия 1.0.1 завершает согласованный объём исходников. Установленная приёмка ожидает владельца.

| Решение | Статус | Согласованное поведение |
|---|---|---|
| ACHRON-D13 | APPROVED | Пакетная диагностика зарегистрированных эпизодов через ACP. |
| ACHRON-D14 | APPROVED | Завершение доказуемой операции. Для недоказуемой истории использована управляемая ручная сверка. |
| ACHRON-D15 | APPROVED | Владельческая проверка связи принятой анкеты, KB и игрового аккаунта. |
| ACHRON-D16 | APPROVED | Плановые напоминания DEFERRED / OPTIONAL. Действуют штатные уведомления AAM. |

| Подэтап | Статус исходников | Результат |
|---|---|---|
| ACHRON-FINAL-A | IMPLEMENTED | Общий обзор, фильтры, пагинация, ограниченные возобновляемые пакеты и отдельное подтверждение изменений. |
| ACHRON-FINAL-B | IMPLEMENTED | Проверяемая контрольная запись для прерванного учёта подтверждённого IC-поста. Неизвестные PID и конфликтующая история сверяются вручную. |
| ACHRON-FINAL-C | IMPLEMENTED | Диагностика старых связей и повторная сверка после подтверждения владельцем. |
| ACHRON-FINAL-D | IMPLEMENTED | Плановые напоминания DEFERRED / OPTIONAL. Существующие сроки ожидания и уведомления сохраняются. |

#### Ручная приёмка ACHRON-UAT-01–58

| Сценарий | Предмет проверки | Установленная приёмка |
|---|---|---|
| ACHRON-UAT-01 | Штатная установка, Enable и Update. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-02 | Два самостоятельных маршрута, независимая доставка ресурсов. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-03 | Регистрация новой игровой темы. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-04 | Неигровая тема не регистрируется. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-05 | Регистрация старых тем с предпросмотром, без исторических уведомлений. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-06 | Игровая дата не зависит от реальной даты публикации. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-07 | Диапазоны дат, одинаковые даты, разные календарные ревизии и некорректные значения. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-08 | Отсутствующая legacy-дата не подменяется вымышленной. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-09 | Интеграция AdvancedThreadFields и корректное обновление проекции. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-10 | Добавление и подтверждение участников, проверка связи с персонажем. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-11 | Циклическая очередь трёх участников. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-12 | Свободная очередь без ошибочного назначения хода. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-13 | GM-управляемая очередь и журнал override. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-14 | Ответ вне очереди не блокируется и не продвигает очередь. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-15 | OOC и служебные сообщения не двигают очередь. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-16 | Повторная обработка одного PID не создаёт второй переход. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-17 | Одновременные ответы и конфликт версии состояния. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-18 | Пропуск, исключение текущего участника и изменение порядка. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-19 | Пауза, возобновление и отсутствие лишних уведомлений. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-20 | Завершение, повторное открытие и отдельное закрытие темы MyBB. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-21 | Модерация отложенного сообщения. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-22 | Редактирование, удаление, скрытие и восстановление учтённого поста. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-23 | Перемещение сообщений и тем, неоднозначные случаи, безопасная сверка. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-24 | Восстановление незавершённой операции. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-25 | Один подтверждённый переход — одна доставка уведомления AAM. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-26 | Недоступный AAM и восстановление доставки без слепых повторов. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-27 | Связанные аккаунты AAS, переключение и отзыв разрешения. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-28 | Гость, закрытые темы, модерация, парольные форумы и отсутствие утечек. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-29 | Поиск, фильтры, сортировка и пагинация хронологии. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-30 | Сводка и фильтры Episode Checker, корректный счётчик «Мой ход». | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-31 | Проверка CSRF, подмена идентификаторов и попытка чужого управления. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-32 | Panel showthread без конфликтов с ATF, ATFields, Quick Reply и ACS. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-33 | Десктоп 1440 px. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-34 | Планшет 834 px. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-35 | Мобильные размеры 390/320 px. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-36 | Шесть семейств ATF, светлый/тёмный режим, пользовательский акцент. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-37 | Отключённые ATF/AdvancedMenu/AAS/AdvancedThreadFields в пределах поддерживаемых возможностей. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-38 | Отсутствие Plotter, работа самостоятельного API Chronology и авторизованные проекции. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-39 | Независимость от боевых раундов ACS. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-40 | Disable/re-enable, сохранение данных и отсутствие исторической рассылки. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-41 | Повторяемость обновления, диагностика незавершённой схемы и восстановление. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-42 | Условные ресурсы, bounded queries, отсутствие новых N+1 и глобального сканирования. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-43 | Диагностика нескольких зарегистрированных эпизодов с пропущенными PID. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-44 | Ограниченные пакеты, пагинация, продолжение после прерывания и отсутствие сканирования на публичных запросах. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-45 | Предпросмотр сохраняет игровое состояние. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-46 | Устаревший предпросмотр, конкурентный пост, новая ревизия и изменение ACL блокируют применение. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-47 | Восстановление подтверждённой фиксированной очереди из прерванного учёта IC-поста. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-48 | Неизвестная классификация или отсутствующий наблюдавшийся ход требуют ручной сверки. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-49 | Free сохраняет подтверждённую активность. GM завершает подтверждённое действие без выдуманного назначения. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-50 | GM override, пропуски, паузы, изменение состава и неоднозначная история учитываются при сверке. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-51 | Повтор и частичный сбой сохраняют единственный переход, один PID и уникальные события. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-52 | Ручная коррекция текущего участника с причиной и ревизиями в журнале. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-53 | Тихое восстановление и сохранение квитанций AAM. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-54 | Неподтверждённые старые связи сохраняются и исключаются из активной очереди и уведомлений. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-55 | Подтверждённая владельцем коррекция связи и повторная сверка. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-56 | Скрытие закрытых тем и недоступных персонажей в общей диагностике. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-57 | Повторный Update, Disable/Enable и сохранение данных 1.0.0. | NOT_RUN / NOT_VERIFIED |
| ACHRON-UAT-58 | Уведомления о начале хода при отсутствии плановых напоминаний. | NOT_RUN / NOT_VERIFIED |

AdvancedPets остаётся самостоятельным проектом с действующей очередью APETS-01–14 (см. раздел выше); не переносить его данные в Plotter/Chronology. Новые модули не блокируют Classic, Spatial и завершение Studio. Остальные идеи аддонов отложены до отдельного согласования.

## Общий долг

Исторические findings из [ROADMAP до консолидации](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/ROADMAP.md) — сначала сверить исходники, не считать автоматически существующими. Исторические аудиты доступны на том же immutable revision. Новые результаты не подменяют старые отчёты.


### AF-EXTERNAL-ECOSYSTEM-01 — инфраструктура внешних плагинов MyBB

Статус `IMPLEMENTED / OWNER_ACCEPTANCE_PENDING`. База реализации `2d807c62`. Развёртывание и ручная приёмка остаются у владельца. Проверки целостности включают `git diff --check`, `git status --short`, `git diff --stat` и `php -l` для изменённых PHP-файлов на локальном PHP 8.4.29 CLI.

| Этап | Результат и границы |
| --- | --- |
| A · AF-ACP-BRIDGE-01 | Штатный bootstrap AFO на формах форумов, сохранение поля и обновление кеша. AF синхронизирует старую запись кеша для подтверждённого или отсутствующего моста. Изменённый мост проверяет владелец. |
| B · PLH-02.1 | Проверка ZIP, приватное хранилище, стандартные ACL MyBB, проверка путей и атомарная запись с блокировкой. |
| C · PLH-02.2 | Частный реестр, предпросмотр, установка, обновление, резервное копирование, откат, восстановление и управляемое удаление. Файлы прежней поставки учитываются как непроверенные. БД плагина обслуживается отдельно через MyBB. |
| D · PLH-02.3 | ACP PluginLoaderHub 2.0 с каталогом, установщиком, зависимостями, историей, резервными копиями, диагностикой и настройками. |
| E · PSS-02 | Plugin Settings Shortcuts 2.0 использует метаданные штатного списка, разрешает ссылки по приоритетам и учитывает права ACP. |
| F · PL-COMPAT-01 | PluginLibrary 13 сохраняет API и происхождение. Исправлены проблемы совместимости PHP, включая XML и необязательные значения. |
| G · AF-DIST-01 | Демонстрационные файлы исключены из распространяемой поставки. Независимые компоненты описаны отдельно. |
| H · Документация | Зафиксированы границы, настройка, порядок развёртывания, восстановление и ручная матрица. |

[Развёртывание и приёмка PluginLoaderHub](addons/pluginloaderhub/README.md) · [AFO и миграция моста](addons/advancedfontawesome/README.md) · [Быстрые ссылки](addons/plugin_settings_shortcuts/README.md) · [PluginLibrary и поставка](ARCHITECTURE.md#8-независимые-компоненты-mybb)


### AF-EXTERNAL-SELF-INSTALL-01 — автономная поставка служебных плагинов

Статус `IMPLEMENTED / OWNER_ACCEPTANCE_PENDING`. PluginLoaderHub и Plugin Settings Shortcuts обновлены до 2.1.0. PluginLoaderHub устанавливает и восстанавливает два ACP-маршрутизатора по декларации ресурсов. Для изменённых файлов предусмотрено подтверждение и резервная копия. MyLanguage загружает RU/EN напрямую из каталогов плагинов. Ручная приёмка на MyBB 1.8.41 / PHP 8.5.12 остаётся у владельца. [Миграция PluginLoaderHub](addons/pluginloaderhub/README.md) · [Миграция Plugin Settings Shortcuts](addons/plugin_settings_shortcuts/README.md)


### ASB-COMPLETE-01

AdvancedSignatureBuilder 1.1.0 расширяет четыре имеющиеся композиции. ASB управляет содержимым, раскладкой и ограниченными CSS-эффектами. ATF и AdvancedAppearance по-прежнему отвечают за семейства, рамки и персональное оформление. Адаптивность зависит от ширины контейнера. Пользовательский код ограничен серверным подмножеством HTML/CSS и по умолчанию выключен. Нативный MyBB BBCode сохраняется.

| Этап | Состояние исходников |
| --- | --- |
| ASB-01.A | Сверены текущая модель, вывод, права, публикация, CSS и контракты аддонов. |
| ASB-01.B | Добавлены расположение изображений, выравнивания, ссылки и варианты ширины. |
| ASB-01.C | Контейнерная раскладка подписи и одноколоночный fallback. |
| ASB-01.D | Настройки в редакторе и три ширины общего предпросмотра. |
| ASB-01.E | Реестр CSS-эффектов с проверкой допустимой цели. |
| ASB-01.F | ACP, разбор HTML/CSS, ограничения, диагностика и нативное представление. |
| ASB-01.G | Сохранены владельцы визуальных контрактов, семейные токены и пресеты. |
| ASB-01.H | Совместимое расширение v1, проверка нативным MyBB и защита от устаревшей публикации. |
| ASB-01.I | Общий рендерер, контекстная доставка ассетов и переиспользование результата в запросе. |

Установленная [матрица ASB-UAT-01–22](addons/advancedsignaturebuilder/INTEGRATIONS.md#asb-uat-0122) ожидает проверки владельцем. [Обновление через ACP](addons/advancedsignaturebuilder/README.md#asb-complete-01--advancedsignaturebuilder-110) · [Контракт реализации](design/signature/advanced-signature-builder.md#asb-complete-01--модель-и-публикация).

### AF-ACP-UNIFICATION-01 — общее оформление ACP и служебные плагины

Статус `IMPLEMENTED / OWNER_ACCEPTANCE_PENDING`. AF 1.2.3 включает общий стиль ACP по умолчанию. Plugin Settings Shortcuts и PluginLoaderHub 2.1.1 сохраняют автономную поставку. PluginLibrary публикует ревизию AF 1.0.0 при API 13.

| Этап | Результат |
| --- | --- |
| A–B | Токены AGE/AF, общий CSS для штатной оболочки и форм, переключатель и серверное аварийное отключение. |
| C | Каталог AF с поиском, состоянием, настройками, диагностикой и прежними действиями жизненного цикла. |
| D | Группы настроек определяются с учётом имён параметров. Добавлены прямой переход, несколько групп и диагностика кандидатов. |
| E | Раздельная диагностика причины, мастер первоначальной настройки, подтверждение пути и проверка действующего ACL. |
| F | PluginLibrary 13 с независимой ревизией AF, диагностикой наличия и импортом скалярных значений из XML-выгрузки. |
| G–H | Адаптивная оболочка и локальная прокрутка штатных таблиц. Специализированные поверхности и публичный предпросмотр ATF сохраняют локальные стили. |
| I | Обновлены архитектура, миграции, результаты наблюдений владельца и сценарии приёмки. |

Ручная проверка владельцем включает включение, отключение и аварийный переключатель, ACP без AGE или ATF, каталог и ACL, сохранение штатных настроек и обе локализации. На узком экране проверьте формы, таблицы, вкладки и взаимодействие клавиатурой. В переименованном ACP сверяйте AGE, ATF Theme Studio, AdvancedAppearance, FastNews, ACS, AdvancedInventory, AdvancedShop и диагностику AF. Отдельно проверьте iframe и публичные страницы ATF. [Архитектура](ARCHITECTURE.md) · [PluginLoaderHub](addons/pluginloaderhub/README.md) · [Plugin Settings Shortcuts](addons/plugin_settings_shortcuts/README.md)

### AF-ACP-UNIFICATION-02 — унификация ACP и устранение регрессий

AF 1.3.0 и PluginLoaderHub 2.2.0. Серверная приёмка `OWNER_ACCEPTANCE_PENDING / NOT_VERIFIED`. Код кандидата основан на `0832931d` после AF-ACP-UNIFICATION-01 и двух этапов автономной поставки.

| Этап | Результат |
| --- | --- |
| A–B | Каталог возвращается к аддону с прежним поиском и фильтром. Общий toast подхватывает успешные сообщения MyBB. Lifecycle проверяет направления версий на сервере, продолжает прерванную операцию отдельно и обслуживает проверенный маршрут AdvancedCharacters. |
| C–D | Меню действий поверх карточек, управление с клавиатуры, адаптивная сетка на всю ширину рабочей колонки. |
| E | Общая оболочка, штатные формы и таблицы, варианты AF Dark, AF Light, системный и исходный MyBB. AGE, ATF и редакторы сохраняют профильную компоновку. |
| F | Первый запуск PluginLoaderHub ведёт в мастер при наличии полномочий. Мастер предлагает проверенный путь, показывает причину отказа и возвращает в «Пакеты» после сохранения. |
| G–I | Локальная проверка на MyBB 1.8.41, PHP 8.4.27 и MariaDB 11.8.9. Установленная конфигурация WARP остаётся в матрице владельца. |

[Обновление без переустановки и матрица приёмки](contracts/AF_ACP_DESIGN_SYSTEM.md) · [PluginLoaderHub](addons/pluginloaderhub/README.md)

### AF-MNT-COMPLETE-01 — комплексная стабилизация AdvancedFunctionality

P0. Исправления по исходникам частично завершены. База работы [615fdf11](https://github.com/CaptainPaws/mybb-advancedfunctionality/commit/615fdf11362fa7a2a62ef6fc890260a1d2b37707) после #1354. В ветку включён последующий #1355 с политикой проверок ACS. Приёмка установки отложена до проверки владельцем по матрице ниже.

| ID | Приоритет / зона и критерий |
|---|---|
| AF-MNT-01 | P0. Disable standalone AccountSwitcher, BuddyList, Gallery, PostCounter, Wanted, Balance; owned aliases удалены либо безопасны, старые URL не дают fatal, re-enable восстанавливает. APF-RECOVERY: корректно восстанавливать шаблонные патчи при Enable и снимать только свои при Disable, cache/markers/значения сохранять. Сверить lifecycle различия, не вызывать все install/activate callbacks глобально. |
| AF-MNT-02 | P1 stored HTML PostCounter whitelist; P2 TLS SmartUrlTitles fail closed и SSRF. Сохранить разрешённое оформление; запретить активный контент и неподтверждённые сетевые назначения, сохранить безопасный отказ. |
| AF-MNT-03 | P1 CSS N+1/repeat final delivery, P2 discovery/lang/runtime sync/XMLHTTP owner routing, P3 HTML passes. Request-local reuse и корректная инвалидация; сохранить theme inheritance, порядок/условия ресурсов и lazy fragments/modal, ACP, native MyBB AJAX, gateway и output semantics. Не заявлять ускорение без замера владельца. |
| AF-MNT-04 | P1 capability guards ACS→KB/CS/ATF, CS→Inventory, Shop→Inventory, Wanted→ThreadFields; KB→Characters/AET, AE fonts graceful. Hard/soft зависимости по контракту, надёжный отказ зависимой write-операции до расходов, никаких прямых owner writes/fallback в обход gates. |
| AF-MNT-05 | P1 Shop не мигрирует Appearance af_aa_active; P2 Inventory no include migration, AAM task owner, PosterAvatar Disable markers. Соблюдать владельцев af_shop_orders/af_aa_slot_grants/af_aa_active и receipt/recovery; не удалять дубли автоматически, перенос legacy migration только в допустимый управляемый путь, без пользовательского DDL/DML при обычном запросе. AAM task lifecycle уже переработан AF-CORE-TASKS-01 — сверить regression, не переписывать. |
| AF-MNT-06 | P1 Canvas/RAF ElementTheme, Origin Variant percent; P2 ATF atomic lease, ARPG pipeline, Appearance raw URL. Сверить текущие договорённости и источники, запретить самовольное изменение канона, игрового баланса и уже закреплённых ревизий. Исправить только доказанное отклонение от действующего канона. |
| AF-MNT-07 | P2 dependency policy, RU/EN front/admin, FakeOnline frontend, legacy blacklist Gallery/Inventory/PostCounter/APF/Shop/ForceRefresh/Balance. Сохранить действующие ключи/префиксы, разрешённые legacy configs и маршруты; переход на contextual только при совместимости. |
| AF-MNT-08 | P2 APUI apstudio route, IndexRedirect subdir; P3 PHP 8.5 MyLanguage dynamic properties, JSB name/version/globals, fastnews_admin structure, cache schema docs. Не переименовывать advancedjsbandle, fastnews_admin.php и публичные/installed IDs только ради унификации; доказать дефект и согласовать совместимый переход при необходимости. |
| AF-MNT-09 | P2 uninstall retention Appearance/FA/Gallery/APF/APUI/FakeOnline; сохранить все данные при Disable, destructive uninstall только с утверждённой политикой, явной авторизацией и документированным восстановлением. Не выполнять удаление production данных. |

#### Результаты сверки AF-MNT

| ID | Актуальность и результат | Evidence | Статус | Приёмка |
|---|---|---|---|---|
| AF-MNT-01 | Подтверждено. Disable удаляет принадлежащие аддонам aliases AccountSwitcher, BuddyList, Gallery, PostCounter, Wanted и Balance по признакам владения. PosterAvatar снимает свои маркеры. Core учитывает явный отказ стандартного install. | 44cdf43c, deactivate и alias helpers | AWAITING_MANUAL_ACCEPTANCE | 01, 03, 08 |
| APF-RECOVERY | Подтверждено. Штатный install восстанавливает шаблоны и патчи APF. ACP показывает применённые патчи, возможные изменения и неполные маркеры. Активный каталог шаблонов ATF исключён из обработки. | AdvancedProfileFields, af_apf_process_template_patches | AWAITING_MANUAL_ACCEPTANCE | 01, 02, 05 |
| AF-MNT-02 | Подтверждено. HTML PostCounter фильтруется на сохранении и выводе, включая AJAX. SmartUrlTitles проверяет сертификат, имя узла и публичное назначение, закрепляет разрешённый DNS-адрес. | 1e3ac5ba, af_filter_postcounter_label_setting | AWAITING_MANUAL_ACCEPTANCE | 08 |
| AF-MNT-03 | Подтверждено. Повторно используются манифесты, списки CSS и шаблонов, цепочка тем и строки registry в HTML-проходе. Файлы языков переписываются при изменении источника. XMLHTTP использует общее discovery; полную селекцию bootstrap по action нужно проверять отдельно с действующими native и legacy hooks. | a05d8be9, 0813c1d7, af_core_xmlhttp_bootstrap_addons | AWAITING_MANUAL_ACCEPTANCE | 03, 05, 09 |
| AF-MNT-04 | Подтверждено частично. Уточнены guards Wanted → ThreadFields, CharacterSheets → Inventory, Shop → Inventory/Balance/Appearance и Inventory → Appearance. Существующие capability-адаптеры ACS сохраняют проверку владельца, источников и разрешений. Связи KB → Characters/AET и шрифты Editor остаются сценариями ручной проверки. | 6c82d4bf, ACS IntegrationCapabilities, CharacterSheetAdapter, KnowledgeBaseAdapter | AWAITING_MANUAL_ACCEPTANCE | 03, 04, 06 |
| AF-MNT-05 | Подтверждено. Shop убрал DDL и автоматическое удаление дублей из legacy-таблицы Appearance. Checkout использует owner API для slot grants. Нормализация Inventory работает при Enable владельца; конфликт фильтров сохраняет обе записи. Владение задачей AAM уже перенесено в AF Task Manager. | e724ca1d, af_advinv_activation_blocker, [контракт задач](contracts/AF_MYBB_TASKS_CONTRACT.md) | AWAITING_MANUAL_ACCEPTANCE; BLOCKED для разбора дублирующихся legacy-записей | 06, 07, 10 |
| AF-MNT-06 | Исторический запрет Canvas уточнён контрактами Appearance. Текущий ElementTheme останавливает RAF для скрытых эффектов, освобождает detached hosts и исключает postbit. Новые пресеты ограничены typed-schema, legacy URL сохранены. Канон Origin Variant требует решения для уже сохранённых percent-модификаторов. D11 publication транзакционна, а legacy MyBB template lease записывает lease и тело раздельно. Нужны решение по границе транзакций legacy lease и подтверждение обязательных ARPG consumer API. | [Appearance Studio](contracts/ADVANCED_APPEARANCE_STUDIO_CONTRACT.md), [Postbit Studio](design/appearance/advancedappearance-postbit-studio.md), [Origin Variant](contracts/ARPG_ORIGIN_VARIANT_JSON_CONTRACT.md), af_kb_arpg_validate_origin_variant_modifier, af_adaptivethemeframework_acquire_template, ATF src/Build/Publication.php | BLOCKED | 05, 06, 10 |
| AF-MNT-07 | Подтверждено. FakeOnline получил канонические RU/EN front/admin секции. Gallery, Inventory, PostCounter, APF, Shop, ForceRefresh и Balance уже используют contextual delivery. Действующие ограничения legacy blacklist сохранены. | fakeonline/manifest.php, frontend секции целевых манифестов | AWAITING_MANUAL_ACCEPTANCE | 03, 05, 07 |
| AF-MNT-08 | Подтверждено. IndexRedirect учитывает путь форума в bburl. APUI доставляет оформление по своим response facts, apstudio.php принадлежит Appearance. MyBB 1.8.41 объявляет AllowDynamicProperties. Установленный ID JSB, имя fastnews_admin.php и runtime-артефакты сохранены. | af_indexredirect_init, advancedprofileui/manifest.php, [MyLanguage 1.8.41](https://github.com/mybb/mybb/blob/mybb_1841/inc/class_language.php#L11) | AWAITING_MANUAL_ACCEPTANCE | 03, 05, 09 |
| AF-MNT-09 | Подтверждено. Uninstall с данными Appearance, Gallery, APF, APUI, FakeOnline или иконками форумов выдаёт AF_UNINSTALL_RETENTION_REQUIRED до удаления. Политику очистки и восстановления данных утверждает владелец. | e3fd951c, af_require_empty_addon_storage | BLOCKED для удаления установок с данными | 01, 07, 10 |

Владельческие решения, открытые на момент COMPLETE-01: канон сохранённых Origin Variant percent и ARPG consumer API, атомарность legacy ATF lease, конфликты Inventory/af_aa_active и retention. **Утверждены 26.12.2026 (AF-MNT-D01–D05)** — см. COMPLETE-02 ниже; реализация и приёмка ещё не завершены.

#### Матрица ручной приёмки AF-MNT

| ID | Сценарий и ожидаемый результат |
|---|---|
| MNT-UAT-01 | На копии форума проверить чистый install, обновление и Enable → Disable → Enable. Повторить включение, проверить старые alias URL и конфликт с чужим файлом. Настройки, медиа, история и пользовательские данные сохраняются. |
| MNT-UAT-02 | Повторить Enable/Disable APF на стандартных, пользовательских и ATF-шаблонах. Проверить профиль, поля, постбиты, secondary avatar, состояние ACP и отсутствие повторных маркеров. |
| MNT-UAT-03 | Открыть index в корне и подкаталоге, forumdisplay, showthread, usercp, профиль, misc, XMLHTTP, standalone, Shop, Inventory, CharacterSheets, KB, Wanted, Characters, Gallery и Appearance Studio. Проверить native AJAX, AF gateway и форматы фрагментов. |
| MNT-UAT-04 | Проверить гостя, игрока, владельца персонажа, модератора, GM, администратора и ограниченного пользователя ACP. Недоступные действия отвергаются с сохранением независимых сценариев. |
| MNT-UAT-05 | Проверить 1440/834/390 px, RU/EN, стандартные/пользовательские темы и визуальные семейства ATF, AFN/Menu, профиль/постбит, lazy/modal/AJAX-фрагменты, Appearance и паузу эффектов ElementTheme. Сверить порядок CSS, каскад, шрифты и отсутствие дублей. |
| MNT-UAT-06 | Проверить обычный и смешанный Shop checkout, Balance, Inventory, слоты Appearance, CharacterSheets, CharacterWorkflow и KB. Повторить запрос и выключить нужного поставщика; списания и частичной выдачи нет. Проверить историю и receipts ACS только в разрешённом diagnostic/test-режиме. |
| MNT-UAT-07 | Сравнить scheduler IDs, расписание, nextrun и пользовательские флаги AF Task Manager. Проверить AAM cleanup, AFN activity, FakeOnline, AFE maintenance и Guard при отключённом владельце. |
| MNT-UAT-08 | Сверить декоративные метки PostCounter, отказ для недопустимого HTML и сетевых назначений SmartUrlTitles, недоверенных сертификатов, чужих aliases и неверного CSRF. Недоступный заголовок оставляет обычную ссылку. |
| MNT-UAT-09 | Сравнить число SQL-запросов, время, память и загрузку ассетов для тяжёлого showthread, native/AF XMLHTTP и modal. Производительность до замеров — NOT_VERIFIED. |
| MNT-UAT-10 | На копии обновить старую схему через ACP владельцев, повторить операцию, проверить совпадающие legacy-записи, отказ Uninstall при наличии данных и восстановление из резервной копии. Сверить настройки, назначения, ID записей и историю. |

Перед выкладкой сохранить копию БД, каталога форума, пользовательских media и файлов планировщика. Выложить ядро и аддоны одним комплектом, реактивировать ядро для синхронизации шлюза, переводов, шаблонов и планировщика. Для старого Shop выполнить штатное включение или обновление Shop. Inventory при включении проверяет legacy-схему. При INV_STORAGE_UPGRADE_REQUIRED, INV_LEGACY_IMPORT_REVIEW_REQUIRED или конфликте фильтров сверить данные с владельцем до следующей попытки. При восстановлении вернуть пакет и соответствующий снимок конфигурации. Сохранённые назначения и купленные слоты восстанавливаются из снимка.

### AF-MNT-COMPLETE-02 — закрытие остаточного технического долга

**PARTIAL · AWAITING_MANUAL_ACCEPTANCE.** База реализации [79bb0361](https://github.com/CaptainPaws/mybb-advancedfunctionality/commit/79bb0361fd83edbe89706b47d1ec0d789aeab1f7) после #1358. База включает ACS Gameplay Core (#1357) и ATF Theme Studio UAT Recovery (#1359). В рабочую ветку также включён #1360; в меню KB сохранены каталог действий ACS и корректировка Origin Variant. Пять решений ниже относятся к COMPLETE-02. Результаты COMPLETE-01 выше относятся к прежней поставке.

#### Утверждённые решения

| ID / статус | Решение и обязательные границы |
|---|---|
| AF-MNT-D01 DECISIONS_APPROVED | Управляемое разрешение конфликтов Inventory (включая legacy subtype/filter) и Appearance af_aa_active. Владелец таблицы диагностирует и показывает конфликт, происхождение, ссылки и последствия; автоматическое объединение допустимо только при доказанной эквивалентности и сохранении данных/ссылок, с архивом исходных записей. Содержательный конфликт — явный выбор уполномоченного администратора, preview, проверка ревизии, журнал, повтор без дублей, восстановление. Не списывать деньги, не удалять покупки/предметы/права/историю, не менять ACS pinned state. Блокировать затронутый write; остальные независимые операции сохранять. |
| AF-MNT-D02 DECISIONS_APPROVED | Новые Origin Variant modifiers — только flat по действующему [контракту](contracts/ARPG_ORIGIN_VARIANT_JSON_CONTRACT.md). Уже сохранённые percent и связанные утверждённые анкеты/снимки сохраняются, в том числе при редактировании несвязанных полей. Не конвертировать percent в flat, не обнулять и не пересчитывать исторические результаты; сохранять подтверждённую действующую семантику legacy. Если она неизвестна, диагностировать и безопасно ограничивать зависимый новый расчёт, не придумывать формулу. Управляемое исправление владельцем с preview, историей и явным подтверждением, без изменения pinned эпизодов. Не распространять ограничение на другие утверждённые типы механических модификаторов. |
| AF-MNT-D03 DECISIONS_APPROVED | Актуализация [ARPG Integration Contract](contracts/ARPG_INTEGRATION_CONTRACT.md) по текущей архитектуре, включая все восемь исторических helper functions (существует / эквивалент / адаптер / не требуется с evidence / доказанный пробел). KB — определения, версии, Meta JSON и нормализация; CS — авторизованная проекция и текущая stat model; Inventory — владение и экипировка; CharacterWorkflow — подтверждённые анкеты и развитие; ACS — игровой resolver, pinned snapshots и операции; AFE — разрешённые вычисления. Формулы и право применения остаются у утверждённых владельцев. Сохранить текущие consumers, совместимые версии, DnD и fail-closed gates. Не воссоздавать исторические API без доказанного потребителя и не создавать второй resolver. |
| AF-MNT-D04 DECISIONS_APPROVED | Атомарность отдельного шаблона legacy ATF Template Ownership (acquire/update/release и восстановление) по [контракту](contracts/ATF_TEMPLATE_COMPATIBILITY_CONTRACT.md). Согласованная запись lease и MyBB template bytes/metadata в одной транзакции при поддерживаемой схеме; lock/CAS, контрольные суммы, read-back, rollback. При невозможности гарантировать транзакцию — безопасный отказ записи/явное recovery по существующей истории, без ложного owned/restored. Не затирать manual override/restore_conflict, не терять previous content/dateline, не удалять ledger. Не изменять D11 publication и не требовать глобальной транзакции пакета шаблонов. |
| AF-MNT-D05 DECISIONS_APPROVED | Три режима: Disable — временное отключение с сохранением данных; Uninstall — удаление только принадлежащей аддону восстановимой инфраструктуры, защищённые данные/ссылки/настройки для восстановления сохраняются; Purge — отдельное необратимое действие с самостоятельным ACP правом, dependency/ownership checks, preview состава удаления, проверяемым экспортом или подтверждённой пригодной резервной копией, явным подтверждением, журналом и безопасным отказом. Не разрешать каскад чужих данных. Не выполнять Purge на production в рамках задачи. Существующий AF_UNINSTALL_RETENTION_REQUIRED сохраняется там, где безопасный Uninstall ещё не обеспечен; не снимать guard без owner реализации. |

#### Результаты этапов COMPLETE-02

| Этап | Статус | Результат и evidence |
|---|---|---|
| 02.1 / AF-MNT-03 | AWAITING_MANUAL_ACCEPTANCE | По манифесту точечно обрабатываются AAM и прямые вызовы ACS. Native, неизвестные и сторонние маршруты оставляют совместимый bootstrap. Core, gateway_stub, 80616156 и дальнейшее ограничение legacy fallback. |
| 02.2 / AF-MNT-05 / D01 | PARTIAL | Инструменты ACP показывают коллизии фильтров, выбор записи Appearance и известные старые подтипы Inventory. Есть проверка плана, блокировка ссылок и резервов, закрытый архив, журнал. Прежние источники импорта показаны без повторной выдачи. Подтипы и старые заказы не переписываются автоматически при Enable. Исправление подтипа при активном ACS Owner Protocol использует блокировку и версию Inventory. Перенос неоднозначных старых выдач требует владельческой сверки с receipts. 33ee5585, c65ca72b. |
| 02.3 / AF-MNT-06 / D02 | AWAITING_MANUAL_ACCEPTANCE | Редактор KB допускает новый flat и сохраняет старые percent той же записи. ACP корректирует выбранный legacy-модификатор с preview, архивом и журналом. Несогласованные проекции блокируют корректировку. CharacterSheets отклоняет неизвестный режим при создании снимка. e038b11b, 63aba80a. |
| 02.4 / AF-MNT-06 / D03 | AWAITING_MANUAL_ACCEPTANCE | Все восемь имён сопоставлены с текущими владельцами и эквивалентами. Новый resolver и дублирующее вычисление не нужны. [ARPG Integration](contracts/ARPG_INTEGRATION_CONTRACT.md#4-сопоставление-исторического-api-с-действующим-контрактом). |
| 02.5 / AF-MNT-06 / D04 | AWAITING_MANUAL_ACCEPTANCE | Acquire, update и release legacy lease коммитят отдельно шаблон с реестром. Неподдерживаемая схема, несовпадающая identity и конфликт восстановления блокируют запись. Core не подтверждает Disable при неполном восстановлении. 70af6b1c. |
| 02.6 / AF-MNT-09 / D05 | PARTIAL | Uninstall шести владельцев снимает воспроизводимую инфраструктуру и сохраняет данные. Отдельный ACP Purge применяет проверенные партии для шести владельцев, блокируя зависимости. Purge физических медиа Gallery, связанные покупки/слоты Appearance и неподтверждённые архивы APUI остаются закрыты. 322f81f3, c7fff42a. |
| 02.7 / остальные AF-MNT | AWAITING_MANUAL_ACCEPTANCE | Сверены текущие пути доставки, APF, owner gates и фоновые задачи. KB использует ElementTheme только при активном владельце. Для каталога KB не требуется AdvancedCharacters, Editor оставляет системные шрифты при отсутствии локальных. Поведение установки проверяет владелец. |

#### Дополнение к ручной матрице COMPLETE-01

- MNT-UAT-02/04/08: повторное включение APF при завершённом и частичном ATF lease, ограниченный ACP, неподтверждённая резервная копия, истёкший CSRF и попытка Purge при активном владельце.
- MNT-UAT-03/09: известные AF actions, native MyBB hooks, legacy и неизвестные маршруты, отключённый owner, JSON/fragments, права/CSRF; измерения времени, памяти и SQL для showthread и XMLHTTP до/после.
- MNT-UAT-06/10: эквивалентные и конфликтующие legacy записи, preview без writes, устаревшая ревизия, повтор apply, восстановление; сохранить ID/ссылки, покупки, историю и действующие резервы.
- MNT-UAT-06: flat и исторический percent при чтении/редактировании/создании; legacy snapshot и принятые анкеты неизменны, неизвестная механика даёт отказ. Проверить актуальные ARPG consumer APIs и отсутствующий provider; DnD не меняется.
- MNT-UAT-05/10: acquire/update/restore одного шаблона, разрыв операции, concurrent edit, manual override/restore conflict, повтор и сохранность исходных байтов/ledger; D11 не затронут.
- MNT-UAT-01/07/10: вместо прежнего общего запрета Uninstall проверять сохранение данных при Disable/Uninstall, повторную установку, конфликт зависимостей, отсутствие права Purge, preview/cancel, изменившийся план, безопасное восстановление. Само destructive действие допускается только на разрешённой изолированной копии с проверяемой резервной копией и явным разрешением владельца; на WARP не запускать для проверки.

Статус COMPLETE-02 по завершении реализации — IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE только при закрытии всех применимых исходных findings. Остатки с доказанным блокером фиксировать PARTIAL/BLOCKED, с конкретной причиной; ALREADY_RESOLVED/NOT_APPLICABLE — с evidence. Итоговый ACCEPTED — только после владельческой MNT-UAT-01–10 с указанным дополнением и закрытия blocking defects. Статические проверки по AGENTS.md; никакого автоматического merge или production writes без отдельного разрешения.


#### Обновление и восстановление COMPLETE-02

Выложите ядро и аддоны вместе. Реактивируйте Core, чтобы обновить ACP proxy и штатный gateway. Сверьте старые установки на копии форума. Подготовка схемы Inventory доступна из раздела legacy-фильтров. Просмотр плана не изменяет пользовательские записи. Для repair сначала сохраните снимок, затем сравните источники и подтвердите конкретный план. При несовместимом движке ATF сохраните содержимое и ledger, прекратите изменения шаблонов и проверьте схему на копии.

Подтверждённые операции сохраняют закрытую копию в af_config_legacy_archive. Идентификатор находится в результате ACP и журнале. Purge также показывает закрытый архив в своём разделе. Восстанавливайте только соответствующие строки с исходными ID на копии. Сначала сравните текущие значения, приобретения, ссылки и резервы с подтверждённым планом. При расхождении сохраните более поздние данные и разберите конфликт владельцем. Для массива модификаторов KB восстановите согласованные Meta JSON, data_json и data block вместе. Для Purge требуется пригодная резервная копия. Возвращение файлов и установочных настроек выполняется из согласованного снимка выпуска.

Не выполнены установленные проверки ACL/CSRF, конкуренции, SQL rollback и использования памяти. Purge и repair не запускались на данных форума.

### AF-MNT-COMPLETE-03 — финальное закрытие технического долга Core и интеграционная приёмка

**P0 · PARTIAL.** Одна задача, один пакет реализации, не новая серия рефакторингов. COMPLETE-01 (#1356) и COMPLETE-02 ([#1361](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1361)) в `main`; базовая точка [e98becb7](https://github.com/CaptainPaws/mybb-advancedfunctionality/commit/e98becb7db355c87ecba2e587663a4505a029d6e). Начинать с фактического актуального main после слияния этой документации, зафиксировать базовый SHA. Результаты COMPLETE-01/02 выше остаются историческими. Открыты 02.2 (D01) и 02.6 (D05); остальные пять этапов 02.* ожидают приёмки. D01–D05 не пересогласовывать и не менять; ручная/установленная приёмка и производительность ещё не подтверждены.

#### Состав задачи и критерии

| Этап | Статус | Требование |
|---|---|---|
| 03.1 — Контроль остатка | PENDING | Сопоставить AF-MNT-01–09, APF-RECOVERY и D01–D05 с актуальными исходниками, COMPLETE-01/02 и последующими коммитами. Только исходные findings и прямые зависимости; результат по каждому — исправление, доказано уже решённым, неприменимость либо конкретный блокер. Не повторять уже выполненную реализацию. |
| 03.2 — D01 / Inventory, Appearance, Shop | PENDING | Довести управляемую сверку исторических выдач и конфликтов до завершённого владельческого процесса; preview, evidence, явный выбор, revision/locks, архив, apply/recovery, идемпотентность, сохранность ссылок и экономических данных. |
| 03.3 — D05 / жизненный цикл | PENDING | Завершить применимые категории хранения/удаления Gallery, Appearance, APUI и сверить все retention guards/шесть владельцев существующего Purge. Безопасная классификация всех затронутых данных и зависимостей; полный жизненный цикл владельцев без потери данных, без принудительного снятия защиты. |
| 03.4 — Сквозная совместимость и безопасность | PENDING | Проверить источники и исправить доказанные регрессии AF-MNT-01–09/APF-RECOVERY; сохранить общие контракты, параллельные изменения ACS/ATF, runtime gates, маршруты, фоновые задачи, assets и owner boundaries. |
| 03.5 — Приёмка, производительность, восстановление | PENDING | MNT-UAT-01–10 с дополнениями COMPLETE-02/03 на разрешённом изолированном стенде. Подготовить воспроизводимую матрицу, замеры до/после, сценарии отказов, инструкцию выкладки и rollback. Ограничения AGENTS.md на выполнение тестов действуют; без явного разрешения/доступа не запускать, оставить владельцу. |
| 03.6 — Итоговая фиксация | PENDING | Обновить этот раздел, применимые README/INTEGRATIONS/контракты; итоговая матрица всех findings с путями, коммитами, результатами проверки и остатками. Один PR, без автоматического merge. |

#### 03.2 — D01: управляемое разрешение исторических конфликтов

Точки входа из #1361: `advancedinventory/modules/LegacyFilterRepair.php`, `LegacyItemRepair.php`, `advancedappearance/legacy-activity-repair.php`, существующие owner API/receipt/recovery Shop, Inventory и Appearance, `admin/owner-maintenance.php`. Пути относительно каталога AdvancedFunctionality; сверить с текущим кодом. Не считать отсутствие receipts доказательством отсутствия покупки/выдачи.

- Выявлять конкретный конфликт, происхождение и имеющиеся receipts/operations, владельца, ID, ссылки, количество/состояние, назначения, слоты, резервы и историю; различать подтверждённый дубль, разные легитимные выдачи, ошибочную привязку, неполные или противоречивые данные. Не угадывать соответствие по одному имени, времени или совпавшему subtype.
- ACP: read-only план с исходными ключами и предлагаемым результатом, обоснованием, степенью доказанности, списком зависимостей и причинами блокировки. Автоматическое объединение только при доказанной эквивалентности; для содержательных конфликтов — явное решение уполномоченного администратора по конкретной записи. Не предоставлять действия, требующие выдумать покупку/квитанцию или потерять право/имущество; при недостаточных данных — оставить защищённый конфликт, указать недостающие evidence и способ повторной сверки. Реализация инструмента не требует фактического выбора для каждой записи production.
- Apply: POST + CSRF + ACP capability, перепроверка владельца/состояния/ссылок под совместимыми блокировками, проверка fingerprint/revision, архив исходного состояния, экономически и транзакционно согласованный write через действующий owner API; rollback при любом сбое, read-back, журнал и idempotency. При ACS Owner Protocol использовать действующие lock/version/reservation semantics; не создавать второй writer. Проверять конкурентную выдачу/изменение экипировки и конфликт с активной операцией до записи.
- Recovery: связать исходный план, архив и итоговые идентификаторы; предоставить безопасный предпросмотр восстановления, явно проверять более поздние приобретения/зависимости и версии. Не откатывать новые легитимные данные; безопасный отказ, если восстановление нарушает целостность. Сохранить `af_config_legacy_archive` и существующие журналы, не раскрывать чувствительные данные неподходящим ACP ролям.
- Запрещены автоматическая повторная выдача/списание/возврат средств, удаление исторических receipts, потеря покупок/предметов/прав/ID, произвольное изменение ACS pinned state, массовая миграция при include, обычном запросе или Enable. Независимые операции должны оставаться доступны. Критерий: любой поддерживаемый разрешимый случай имеет безопасный управляемый путь; неразрешимый из-за реальных данных — доказанный per-record блокер, не отсутствие реализации.

#### 03.3 — D05: завершение Disable / Uninstall / Purge

Использовать существующие Core lifecycle, `admin/addon-purge.php`, `admin/owner-maintenance.php`, владельческие механизмы. Текущие категории TARGETS: Appearance presets, FontAwesome forum icons, Gallery albums, APF values, APUI template backups, FakeOnline state. Провести ограниченную сверку retention guards и всех применимых категорий хранения/ссылок этих владельцев и доказанных зависимостей; для прочих существующих guards определить статус, не удалять чужие данные и не объявлять весь каталог аддонов безопасным без evidence.

- Disable сохраняет данные, настройки, историю, архивы, права, медиа; снимает только собственные runtime hooks, aliases/markers и останавливает собственные задачи. Enable восстанавливает использование данных штатно и идемпотентно. Uninstall удаляет лишь воспроизводимую собственную инфраструктуру, оставляет необходимые schema/data/settings и идентификаторы для reinstall; корректный отказ/диагностика для неподдерживаемого сценария. Не обнулять состояние чужих потребителей.
- Gallery: определить реальные owner storage roots по действующему контракту, внешние/физические объекты, связи с альбомами/потребителями, queued jobs и shared media. Для доказанно принадлежащих и неиспользуемых файлов — управляемый план удаления с проверкой canonical path, symlink/traversal, прав, версии/хэша, квитанцией/архивом, пригодным backup и возобновляемым recovery при частичном отказе filesystem/DB. Не считать filesystem частью SQL-транзакции; использовать существующий владелец и безопасный порядок/компенсацию. Не удалять директории рекурсивно, внешние URL, чужие или используемые файлы. Если владение/ссылки не доказаны, объяснить отказ и необходимые данные.
- Appearance: классифицировать presets, active assignments, grants/купленные слоты, Inventory/Shop/Balance receipts, историю и ссылки иных владельцев. Purge только для доказанно независимых собственных сущностей; покупки, оплаченные права и чужие квитанции сохранять, без каскада/автоматической компенсации. Для зависимой записи — детальная диагностика и безопасный владельческий путь там, где это разрешено существующим контрактом; иначе retention обязателен. Не приравнивать отключение аддона к отсутствию зависимостей.
- APUI: сверить template identity, bytes/metadata, checksum, маркеры, актуальные lease/историю ATF, состояние восстановления и manual overrides. Подтверждённые безопасные к удалению архивы — управляемый план; для неподтверждённых — действующий recovery/сверка по владельцу, без затирания пользовательских правок, без ложного restored/owned. Невосстановимые или используемые архивы остаются под защитой.
- Общие требования Purge: отдельная ACP capability, POST/CSRF, запрет при активном владельце/блокирующих потребителях/фоновых операциях; read-only preview ограниченной партии с точными ключами/файлами, зависимостями и причинами отказа. Проверяемый экспорт или явное подтверждение владельцем пригодной резервной копии с идентификатором, охватывающей именно эти данные/файлы и версию плана; не выдавать введённую строку за автоматически проверенную копию. При неподтверждённой/неподходящей копии отказ. Повторный fingerprint, блокировки по существующим owner protocols, проверка refs перед записью, журнал/архив, повтор и восстановление; никаких каскадов, SQL DDL/reset, purge при Disable/Uninstall, global cleanup, production Purge или Repair. Если по контракту категория никогда не должна удаляться, фиксировать PROTECTED с evidence/причиной, не искусственно расширять Purge. Не считать защитный отказ незакрытым техдолгом, если безопасный жизненный цикл и доказанная политика реализованы; отсутствие необходимого управляемого пути остаётся PARTIAL/BLOCKED.

#### 03.4 — Регрессионные границы и итоговая трассировка

Не изменять MyBB Core, архитектуру AF, public API/installed IDs/hooks/event names, значения пользователей, игровой баланс, утверждённые анкеты, pinned revisions, ledger, маршруты, схемы/форматы хранения без отдельного разрешения. Не перестраивать ACS/ATF Studio/AFE и не добавлять новые функции аддонов. Новые зависимости, миграции, массовые записи и расширение полномочий — вне задачи без отдельного согласования. Исправлять только доказанные отклонения непосредственно в владельце; при пересечении с параллельной работой не затирать чужие изменения. MyBB 1.8.41, PHP 8.5.12, реально используемые worker/task-пути PHP 8.1, MySQL 8.0.46; не навязывать PHP 8.1 всему проекту. Учитывать VPS 2 CPU / 4 GB RAM, contextual/lazy delivery.

| Findings | Обязательные контрольные связи / приёмка |
|---|---|
| AF-MNT-01 + APF-RECOVERY | Core lifecycle, routing/aliases, PosterAvatar, APF markers/cache/values, secondary avatar, APUI/Appearance/ATF ownership; повторный Enable и ручные templates. UAT-01/02/03/05/08. |
| AF-MNT-02 | PostCounter whitelist при записи и выводе, обычный и AJAX; SmartUrlTitles TLS/SSRF/redirect/rebinding и обычная ссылка при отказе. UAT-08. |
| AF-MNT-03 | Discovery/manifest/lang/theme inheritance, cache invalidation, HTML passes; AAM/ACS direct, AF/native/legacy/unknown XMLHTTP, third-party hook order, modal/JSON, no duplicates. UAT-03/05/09. |
| AF-MNT-04/05 | ACS/KB/CS/ATF, CS/Inventory, Shop/Balance/Inventory/Appearance, Wanted/ThreadFields, KB/Characters/AET, Editor/fonts; absent/disabled provider, no partial expenses, owner writes, D01, tasks. UAT-03/04/06/07/10. |
| AF-MNT-06 | D02 flat и legacy percent, D03 восемь исторических API, DnD; D04 atomic template+lease, ATF D11 без изменений; ElementTheme RAF/detach/visibility, Appearance typed schema и legacy URL. UAT-05/06/10. |
| AF-MNT-07/08 | RU/EN, FakeOnline manifest, contextual/blacklist, APUI vs Appearance apstudio.php, IndexRedirect root/subdir, PHP runtime, JSB/AFN installed identifiers. UAT-03/05/07/09. |
| AF-MNT-09 | D05, Disable/Uninstall/Reinstall/Purge, владельцы/защищённые данные, AF Task Manager и независимые потребители. UAT-01/04/07/10. |

Сохранить обе страницы ACP KnowledgeBase (ACS action catalog и Origin Variant correction), текущие ACS non-combat/Stage 4 production gates и owner protocols, ATF Theme Studio runtime/preview/lease, AF Task Manager scheduler IDs/nextrun/user flags. Не переносить незавершённые независимые задачи ACS/ATF в AF-MNT и не обходить их gates ради зелёной матрицы.

#### 03.5 — Приёмка и доказательства

Сначала обязательные лёгкие проверки AGENTS.md: git status/diff/check/stat, php -l только изменённых PHP, проверка непротиворечивости затронутых контрактов. Функциональные/DB/UI/benchmark сценарии ниже — матрица владельческой приёмки; Codex может выполнять их только на явно авторизованном изолированном стенде с разрешением на соответствующие тесты/fixtures/изменения данных. Это ТЗ не даёт доступа к WARP, не разрешает destructive operations на production, не отменяет запреты AGENTS.md. При отсутствии разрешения или окружения подготовить точные шаги, ожидаемые результаты и передать владельцу; NOT_RUN/BLOCKED_ENVIRONMENT, а не PASS. Разработка продолжается по независимым этапам без ожидания приёмки.

- Вся MNT-UAT-01–10 и дополнения COMPLETE-02 обязательны; clean install и upgrade с предыдущей совместимой версии на копии с релевантными legacy данными, повтор операций, сохранение ID/значений/строк и файлов; сравнение до/после. Фиксировать исходную/итоговую версию, фактическую среду, сценарий, evidence и результат.
- D01: подтверждённый дубль, две легитимные выдачи, отсутствующая/противоречивая квитанция, ссылки/резервы и активная операция ACS; preview/cancel без writes, stale plan, конкуренция, повтор apply, SQL rollback, восстановление с более поздними покупками (отказ без потерь). D05: доступ с/без права, неверный CSRF, активный owner/consumer, отсутствие доказанного backup, смена плана, ID/файл вне scope, shared/external media, dangling links, отказ filesystem/DB, manual override/lease, сохранённая покупка, повтор install и восстановление. Фактическое destructive действие — только с отдельным разрешением и пригодной копией на изолированных данных, иначе не запускать.
- Производительность (UAT-09): на одной и той же конфигурации сравнить снимок до COMPLETE-01 либо иной явно указанной сопоставимой базы с кандидатом; одинаковые данные, права, темы, размер страниц, cold/warm cache, несколько прогонов, median и разброс времени, SQL count, peak memory, assets/bytes и XMLHTTP bootstrap. Тяжёлый showthread, index, Shop/Inventory/CS, native/AF XMLHTTP и modal; объяснить доказанные регрессии, исправить связанные с задачей, не обещать произвольный процент ускорения. Различать статическую оценку и измерение; нет сопоставимой базы — NOT_VERIFIED.
- Выкладка: согласованный пакет ядра+аддонов, бэкап БД, пользовательских media, файлов/конфигурации и планировщика, проверка совместимости и доступности recovery; штатная реактивация Core и конкретных владельцев только по инструкции, smoke и контроль ошибок. Rollback: предыдущий совместимый пакет, согласованный снимок и последовательность восстановления, отсутствие самовольного отката новых production данных. Подготовить инструкцию, не выполнять выкладку.

#### 03.6 — Definition of Done и отчёт

- Для каждого AF-MNT-01–09, APF-RECOVERY, D01–D05 указать исходный finding, фактический статус, владелец, evidence (файл/символ, коммит), приёмочный сценарий, ограничения. Для D01/05 приложить классификацию остаточных категорий, поддерживаемые действия, основания PROTECTED и конкретные блокеры; не скрывать реальный пробел за общей защитой. Не считать независимый roadmap аддонов частью Core debt.
- Все применимые дефекты закрыты исходниками, включая D01/D05; ALREADY_RESOLVED/NOT_APPLICABLE только с доказательством. При отсутствии открытых дефектов кода — IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE; неразрешимые конкретные записи требуют owner evidence, а не фиктивного объединения/удаления. При незакрытом обязательном требовании — PARTIAL/BLOCKED с точным остатком. Только после UAT-01–10 с дополнениями, подтверждённой совместимости/rollback/производительности и владельческого решения — ACCEPTED, общий техдолг AF-MNT закрыт. Любой FAIL или обязательный неподтверждённый сценарий исключает финальный ACCEPTED.
- Один рабочий branch от актуального main, небольшие логические коммиты по этапам, один PR. Продолжать по всем доступным этапам без промежуточного завершения; не ждать решения по независимым пунктам. Не выполнять auto-merge, force push, destructive Git или production actions. Перед PR сверить свежий main и разрешить только пересечения своей задачи с сохранением чужих изменений; конфликт с незавершённым чужим кодом — владельцу. Обновить Roadmap и только непосредственно затронутую documentation pair/контракты, исторические результаты не переписывать.
- Финальный отчёт: base/current main/final SHA, PR, таблица AF-MNT findings, D01/D05 и 03.1–03.6, изменённые файлы, проверки с точной средой, UAT PASS/FAIL/NOT_RUN/BLOCKED_ENVIRONMENT, сравнимые замеры (либо NOT_VERIFIED), инструкция обновления/rollback, конкретные вопросы владельцу. Не заявлять production readiness только по статическим проверкам.

#### Результат реализации COMPLETE-03

**PARTIAL · AWAITING_MANUAL_ACCEPTANCE.** Исходный `main` — `e98becb7`. Документация #1362 (`6adcda33`) использована с начала работы; её влитый коммит `a98c2438` включён в рабочую ветку.

| Этап | Статус | Результат и остаток | Коммит |
|---|---|---|---|
| 03.1 | IMPLEMENTED | Сверены исторические замечания, результаты #1356/#1361, текущие точки входа и границы владельцев. Трассировка ниже. | #1356, #1361, COMPLETE-03 |
| 03.2 | PARTIAL | Сверка по владельцу, двум Shop orders, точным order lines и Inventory receipts, записям Balance, слотам, резервам и назначениям. Восстановление изменений подтипа и legacy-назначений Appearance с проверкой архива и текущего состояния. Корректировка экономической связи и объединение выданных Inventory-предметов с несколькими легитимными источниками остаются диагностическими. | `c2f6b714` |
| 03.3 | AWAITING_MANUAL_ACCEPTANCE | Привязка подтверждения восстановления копии к fingerprint, партия одного локального медиа Gallery с продолжением по архиву, точечный Purge независимых черновиков Appearance и проверенных архивов APUI. Условия хранения и блокировки ниже. | `c2f6b714`, `a965476a` |
| 03.4 | AWAITING_MANUAL_ACCEPTANCE | Канонические языковые секции в десяти манифестах. Исходники ACS, ATF, Core routing, владельческие контракты и планировщик сверены с целевыми путями. | `e82af932` |
| 03.5 | BLOCKED_ENVIRONMENT | PHP lint изменённых файлов, Git и статическая сверка. MNT-UAT-01–10 `NOT_RUN`, производительность `NOT_VERIFIED`. Сценарии и порядок восстановления ниже. | COMPLETE-03 |
| 03.6 | IMPLEMENTED | Один PR, матрица, процедуры обновления и восстановления. | COMPLETE-03 |

| Finding | Итоговая классификация | Владелец, исходники и исправление | Проверка и остаток |
|---|---|---|---|
| AF-MNT-01 | ALREADY_RESOLVED | Core и владельцы aliases. `advancedaccountswitcher.php`, `advancedbuddylist.php`, `advancedgallery.php`, `advancedpostcounter.php`, `advancedwanted.php`, `balance.php` — callbacks `*_deactivate`; `af_advancedposteravatar_deactivate` снимает свои маркеры (#1356). | Исходники сверены. UAT-01/03/08 — NOT_RUN. |
| APF-RECOVERY | ALREADY_RESOLVED | APF `af_apf_process_template_patches`, APUI, ATF `af_adaptivethemeframework_reserves_template`. Установка возвращает patches APF, диагностика показывает неполные маркеры, а ATF lease защищает содержимое (#1356/#1361). | Исходники сверены. UAT-01/02/05 — NOT_RUN. |
| AF-MNT-02 | ALREADY_RESOLVED | PostCounter/Core `af_filter_postcounter_label_setting` и вывод владельца. SmartUrlTitles, проверка публичного назначения и TLS по пути получения заголовка (`1e3ac5ba`). | Исходники сверены. UAT-08 — NOT_RUN. |
| AF-MNT-03 | ALREADY_RESOLVED | Core `af_core_xmlhttp_bootstrap_addons`, AAM actions и ACS gateway. Кэш discovery/theme/stylesheet и маршрутизация владельца (#1356/#1361). | Исходники и [контракт доставки](contracts/FRONTEND_ASSET_MANIFEST_CONTRACT.md#xmlhttp-and-manifest-ownership) сверены. UAT-03/05/09 — NOT_RUN. |
| AF-MNT-04 | ALREADY_RESOLVED | ACS `IntegrationCapabilities`, `CharacterSheetAdapter`, `KnowledgeBaseAdapter`; Shop `af_advancedshop_checkout_order` проверяет Balance, Inventory, Appearance; Wanted использует ThreadFields guard; KB проверяет ElementTheme; Editor имеет системные шрифты (#1356/#1361). | Исходники сверены. UAT-03/04/06 с активным, отсутствующим и отключённым поставщиком — NOT_RUN. |
| AF-MNT-05 / D01 | PARTIAL | Inventory `AF_ADVINV_LegacyEvidence`, `AF_ADVINV_LegacyItemRepair`, `AF_ADVINV_LegacyFilterRepair`; Appearance `AF_AA_LegacyActivityRepair`; Shop `af_advancedshop_checkout_order`, Balance `af_balance_tx`, AAM/AF Task Manager (`33ee5585`, `8e32f576`, `c2f6b714`, #1258). | PHP lint. UAT-06/07/10 — NOT_RUN. См. остаток D01 ниже. |
| AF-MNT-06 / D02 | AWAITING_MANUAL_ACCEPTANCE | KB `AF_KB_OriginVariantRepair`, редактор KB и CharacterSheets: flat для новой записи, точное сохранение legacy percent в связанных данных (#1361 `e038b11b`, `63aba80a`). | Обе ACP страницы KB присутствуют. UAT-06/10 — NOT_RUN. |
| AF-MNT-06 / D03 | AWAITING_MANUAL_ACCEPTANCE | KB, CharacterSheets, Inventory, CharacterWorkflow, ACS, AFE. Сопоставлены восемь прежних API в [ARPG Integration](contracts/ARPG_INTEGRATION_CONTRACT.md#4-сопоставление-исторического-api-с-действующим-контрактом) (#1361 `5347ba45`). | Контракт сверён, UAT-06 — NOT_RUN. |
| AF-MNT-06 / D04 | AWAITING_MANUAL_ACCEPTANCE | ATF `af_adaptivethemeframework_acquire_template`, release и `af_adaptivethemeframework_reserves_template`: InnoDB, транзакция и read-back на один шаблон, диагностика конфликта (#1361 `70af6b1c`, `fcb1f6a8`). | Контракт сверён. UAT-02/05/10 — NOT_RUN. |
| AF-MNT-06 / отображение | NOT_APPLICABLE для исторического общего запрета Canvas | ElementTheme по актуальному контракту поддерживает эффекты на разрешённых поверхностях с visibility/detach guard и исключением postbit. Appearance сохраняет старые URL; новые пресеты используют typed schema (#1356/#1361). | UAT-05 — NOT_RUN. |
| AF-MNT-07 | AWAITING_MANUAL_ACCEPTANCE | Core `af_sync_addon_languages`, FakeOnline (#1356) и `manifest.php` AdvancedEditor, AdvancedFontAwesome, AdvancedJSBundle, AdvancedMenu, APF, AdvancedThreadFields, ForceRefresh, HeaderWelcomeAvatar, IndexRedirect, SmartUrlTitles (`e82af932`). Contextual delivery и действующие ограничения ассетов из #1356/#1361. | PHP lint. Проверить генерацию RU/EN, frontend и ACP, темы и отсутствие лишних ассетов. UAT-03/05/07 — NOT_RUN. |
| AF-MNT-08 | ALREADY_RESOLVED | IndexRedirect `af_indexredirect_init`, манифесты APUI и Appearance, установленный `advancedjsbandle`, AFN `fastnews_admin.php`, MyBB `MyLanguage` из 1.8.41 (#1356). | Исходники сверены. UAT-03/05/09 и фактические PHP workers — NOT_RUN. |
| AF-MNT-09 / D05 | AWAITING_MANUAL_ACCEPTANCE | Шесть owner uninstall callbacks (#1361); Core `AF_Admin_Addon_Purge`, `AF_Owner_Maintenance`, Gallery `AF_AG_Owner_Purge`, проверка ATF ledger для APUI (`c2f6b714`). | PHP lint. UAT-01/04/07/10 — NOT_RUN. Общий guard `af_require_empty_addon_storage` остаётся доступен, других вызовов в текущих исходниках не найдено. |

**D01.** Из ACP Inventory начните с UID, ID заказа, второго заказа и предмета. Для старых таблиц выдач показываются исходные ID, количество и строки владельца. Подтверждённая современная квитанция связывает конкретные order ID + line с item ID и проверяет хэш payload и результата. Разные order IDs остаются самостоятельной историей даже при доставке в один стек. При несоответствии квитанции, выбранного предмета или владельца сверьте исходные заказы, журналы и фактическую выдачу. Расхождения по старым импортам без сквозных ключей нельзя надежно вывести из имени, времени или подтипа. Авторизованный сценарий записи есть для известного подтипа, коллизии фильтра и выбранного legacy-назначения Appearance. **Остаток по исходникам:** универсальная корректировка ошибочной экономической связи и слияние двух строк Inventory при доказанной общей выдаче не предоставлены. Текущие receipts фиксируют item ID, а существующие Shop/ACS writers не предоставляют поддерживаемого переноса исторической квитанции на другой предмет. Слияние стеков и перепривязка доверенных receipts требуют отдельного владельческого протокола, в том числе для расходованной доли и последующих выдач. Записи до появления квитанций требуют внешнего подтверждения источника. Архивы исправлений подтипов из прежних версий и архивы legacy-назначений без снимка зависимостей остаются читаемыми; для них восстановление выполняется владельцем по проверенной копии.

**D05.** Disable, Uninstall и повторная установка продолжают сохранять защищённые категории. В отдельном Purge доступны значения APF, иконки форумов, состояние FakeOnline, альбомы пустого каталога, проверенные архивы APUI и независимые пресеты Appearance. Личный черновик выбирается по ID. Связанные назначения, приобретённые slot grants, исторические Shop orders, предметы и записи Balance являются PROTECTED. Неопознанные схемы, зависимые шаблоны, активные либо конфликтующие ATF leases и единственный неподтверждённый оригинал остаются сохранёнными. Для APUI проверка сопоставляет tid, sid, title, байты, checksum и dateline, отдельно показывает состояние ATF. При расхождении сохраните архив и сравните собственный исходник, текущий шаблон и ledger в режиме восстановления владельца.

**D05 / Gallery.** Одна партия — один подтверждённый локальный объект со штатным путём владельца и уникальными оригиналом и вариантами. Защищённые, связанные, неаудированные, внешние и неидентифицированные файлы остаются в каталоге. Нужны закрытый форум, отключённые владельцы и затихшие фоновые, внешние и ACP writers. Обнаруженная ссылка или неполный аудит запрещают продолжение. DB-часть удаляет только строку каталога в одной транзакции с архивом строк и отпечатков файлов. Файлы до этой фиксации остаются на месте. После сбоя найдите архив на той же странице, повторите предпросмотр, затем удалите только оставшиеся неизменившиеся файлы. Операция прекращается при изменившемся пути, устройстве, inode, размере или содержимом либо при появлении ссылки. Сверка относится к известным источникам форума и указанному окну обслуживания; оператор подтверждает отсутствие внешних писателей и зависимостей за его пределами.

#### Приёмка и восстановление COMPLETE-03

Все MNT-UAT-01–10 и дополнения COMPLETE-02 остаются обязательными. Перед каждым сценарием сохраните исходные строки, IDs, содержимое/metadata файлов и записи планировщика с копии форума. После сценария сравните их с ожидаемыми изменениями.

| Матрица | Дополнение для изолированной копии | Ожидаемый результат |
|---|---|---|
| 01/02/05/07 | Повторите Enable/Disable/Reinstall и реактивацию Core. Проверьте старые alias URL, ручные шаблоны, partial ATF lease, RU/EN, IDs и флаги задач. | Пользовательские строки, право на купленные слоты и обновления шаблонов сохранены; ACP предпочитает диагностику при конфликте. |
| 03/04/08 | Сверьте native, AF, чужие и неизвестные XMLHTTP actions. Попробуйте открыть формы ограниченным ACP, отправить ошибочный CSRF и POST с неподходящим отпечатком копии. | Сохраняется прежний порядок native/сторонних handlers. Неавторизованная запись, изменённый план и неподтверждённая копия отвергнуты. |
| 06/10 | Сравните одну receipt, два заказа в одном стеке, несовпадающую или отсутствующую receipt, активный ACS reserve и экипировку. Нажмите Preview и Apply дважды; между ними измените строку другой сессией. Повторите после контролируемого отказа SQL. Проверьте восстановление после новой покупки. | История и ресурсы сохраняются. Подтверждение старого плана отвергнуто, ошибки откатывают запись и архив; точное восстановление возможно при прежнем состоянии и останавливается при новой зависимости. |
| 01/04/10 | Gallery с обычным файлом, hardlink, symlink, внешним медиа, ссылкой из поста, общим файлом, album cover, cleanup job и неподтверждённым аудитом. После фиксации каталога смоделируйте отказ удаления второго варианта и повторите по архиву. Сравните защищённые покупки Appearance и архив APUI с изменившимся dateline или ATF lease. | Защищённые строки и файлы на месте. Сбой файлов оставляет запись архива и показывает оставшиеся пути; повтор на изменённых файлах останавливается. |
| 09 | Одинаковая копия MyBB 1.8.41 / PHP 8.5.12 / MySQL 8.0.46. Сравнить `a98c2438` и кандидат. Одинаковые UID, тема, выборка и конфигурация PHP/пула. Снять отдельно 5 холодных и 5 прогретых прогонов index.php, showthread.php, shop.php, inventory.php, charactersheets.php, native/AF XMLHTTP и AJAX modal. | Для каждого пути собрать SQL count, время (медиана и диапазон), peak memory, CSS/JS count и bytes; для XMLHTTP отметить загруженных владельцев. Проверить число HTML-проходов на showthread. Результат до измерений — NOT_VERIFIED. |

1. Сохраните согласованный снимок БД с таблицами пользователей, покупок, шаблонов, архива и версий. Отдельно сохраните пользовательские медиа, текущий комплект файлов, конфигурацию и таблицу `tasks` с tid, nextrun, расписанием и пользовательскими флагами. На копии проверьте восстановление снимка.
2. Выложите Core и аддоны одним комплектом из commit кандидата. Реактивируйте Core штатно. Реактивируйте нужных владельцев по их lifecycle. Проверьте ACP, наличие обеих страниц KB, логи PHP/MyBB, настройки планировщика, возможность чтения истории и критические сценарии матрицы.
3. Для любой выбранной партии Purge сохраните опись строк и файлов с отображаемым fingerprint и ссылкой на копию. Проверьте восстановление именно этой описи. ACP сохраняет аттестацию оператора. На WARP задачи Repair/Purge для этой приёмки не запускались.
4. При сбое остановите писателей затронутого владельца и сохраните новые данные. Для отката кода используйте прежний совместимый комплект вместе с конфигурацией и состоянием lifecycle. Для восстановления данных на копии используйте архив, точное сопоставление ID и ссылок, сверку с новыми законными изменениями. Сначала верните байты Gallery из проверенной копии по исходным путям с контролем SHA-256, затем строку каталога с прежним ID при свободном ключе и согласованных связях. Для APUI сохраняйте пользовательские изменения и ATF ledger. При несовместимости старого снимка с новыми покупками или ссылками сохраните оба снимка и устраните расхождения до восстановления.

### AF-MNT-COMPLETE-04 — финализация Core: D01, безопасный ACP и совместимость обновления/отката MyBB

**P0 · IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE.** Единая задача-продолжение COMPLETE-03, не повтор всей реализации. Контрольная база [2d6a8a81](https://github.com/CaptainPaws/mybb-advancedfunctionality/commit/2d6a8a81cdc7819545547fddc818e52729897c2c), включая ATF 0.49.45 ([#1368](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1368)). Начать с актуального main после слияния спецификации. Исторические результаты COMPLETE-01–03 не переписывать: 03.2 PARTIAL (экономическая связь/слияние Inventory), 03.3/03.4 AWAITING_MANUAL_ACCEPTANCE, 03.5 BLOCKED_ENVIRONMENT (MNT-UAT-01–10 NOT_RUN, performance NOT_VERIFIED). D05 Gallery filesystem recovery и APUI/Appearance protected policy уже реализованы; повторять только при доказанном дефекте. D02–D04 не пересогласовывать.

#### Дополнения к решениям владельца от 27.12.2026

| ID | Решение |
|---|---|
| AF-MNT-D06 | Обнаружение обновления, отката и повторной выкладки поддерживаемого окружения MyBB; хранение последнего успешно проверенного состояния отдельно от наблюдаемого/незавершённого. |
| AF-MNT-D07 | Автоматическая подготовка только доказанно необходимых транзакционных таблиц, через штатное авторизованное обслуживание ACP; переиспользовать ATF 0.49.45, не конвертировать всю БД и не менять настройки сервера. |
| AF-MNT-D08 | Условный предварительный план миграции с предупреждением о блокировках, копии и восстановлении; явное подтверждение, проверка актуальности; автоматическое исполнение после согласия без ручного SQL. Аттестация оператора не равна проверенному бэкапу. |
| AF-MNT-D09 | Целевая проверка совместимости установленных аддонов после изменения окружения; сохранять независимые функции и данные, не отключать всех. |
| AF-MNT-D10 | Безопасная диагностика и recovery при незавершённой миграции или откате MyBB/AF; никаких destructive downgrade, автоматического восстановления неизвестных копий или InnoDB→MyISAM. |

#### Этапы единого пакета

| Этап | Статус | Объём |
|---|---|---|
| 04.1 — Сверка остатка | IMPLEMENTED | Трассировка AF-MNT-01–09, APF-RECOVERY, D01–D05 и новых D06–D10; проверить последующие изменения и текущие миграционные registry, не повторять сделанное. |
| 04.2 — D01 | IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE | Сверка и подтверждённая коррекция экономической связи, исправления подтипов и назначений, архив и восстановление. Неоднозначные строки остаются под защитой согласно окончательному решению владельца. |
| 04.3 — ACP Lifecycle / D05 | AWAITING_MANUAL_ACCEPTANCE | Единый интерфейс для всех строк списка, безопасные формы Uninstall/Purge, разделение Update и destructive actions, доступность по capability, версии кода/установки/схемы. Не выдавать неподдерживаемый Purge за доступную функцию. |
| 04.4 — D06/D09 | IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE | Состояние окружения, detection переходов, target compatibility checks, различение файла/схемы, диагностика per-owner и повторный запуск. |
| 04.5 — D07/D08 | AWAITING_MANUAL_ACCEPTANCE | Общая координация транзакционных требований/предупреждения и штатная подготовка таблиц с существующей ATF реализацией. |
| 04.6 — D10 | AWAITING_MANUAL_ACCEPTANCE | Проверяемое восстановление после сбоя, откат файлов при совместимой схеме или инструкция по согласованному восстановлению БД/файлов/медиа. |
| 04.7 — Приёмка и фиксация | AWAITING_MANUAL_ACCEPTANCE | MNT-UAT-01–10 и дополнения ниже; регрессия, измерения, документация, один PR. |

#### 04.2 — Окончательное решение AF-MNT-D01

Владелец утвердил сохранение исторических строк Inventory, происхождение которых нельзя подтвердить. Универсальное объединение legacy-стеков исключено из обязательного объёма. Неоднозначная запись остаётся доступной для диагностики, сверки Shop/Inventory/Balance и просмотра зависимостей. Две самостоятельные покупки остаются самостоятельными, даже если их доставили в один стек. Совпадение предмета и количества, а также отсутствие receipt не доказывают происхождение.

При доказанном несовпадении item ID сохраняются штатные preview, коррекция связи в отчёте, перепроверка плана и владельца, блокировка, транзакция, архив, повтор и отмена. Сохраняются исправления подтипов и назначений владельцев. Расходованную долю и последующие выдачи показывают по доступному evidence. У живых резервов и операций ACS сохраняется защита. Исходные receipts, replay/lookup, покупки, количество и pinned ACS остаются под прежним контрактом.

Для возможной коррекции, затрагивающей физические стеки, существующие writer и receipt APIs допускают только новые владельческие операции и неизменяемые результаты. Доказательство такой коррекции должно связывать каждую исходную строку с одним событием выдачи, подтверждать расход и последующие операции и охватывать каждую живую ссылку. Текущая сверка не назначает замену адресата для уже выданной квитанции. Расширение доверенного контракта допускается только по отдельному решению владельца для конкретного доказанного случая.

#### 04.3 — ACP: единое безопасное управление аддонами

Точка входа: список Core в inc/plugins/advancedfunctionality.php, AF_Admin_Addon_Purge и AF_Owner_Maintenance, существующие lifecycle/upgrade callbacks и локализация. Текущий Uninstall непосредственно POST из строки; ATF выводит отдельную необработанную кнопку «Обновить ATF». Исправить не только CSS, но и серверный сценарий подтверждения.

- Сохранить текущую таблицу/ACP-тему MyBB; в каждой строке основной Enable/Disable, при реально доступном обновлении отдельное вторичное «Обновить», меню «Действия» (или эквивалент с явными группами). Одинаковые размеры, интервалы, выравнивание и стили для Core и всех аддонов; не размещать Uninstall непосредственно под основной кнопкой. Настройки, диагностика и обслуживание отделены от опасной зоны. RU/EN, клавиатура, фокус, Esc, компактная ширина; destructive действия визуально отличимы, но не только цветом. Не создавать отдельный дизайн ACP.
- Uninstall — отдельный read-only экран/диалог с названием аддона, что удаляется и что сохраняется, зависимостями, отменой и явным подтверждением. Защитить сервер: POST + CSRF, capability, повторная проверка disabled state/owner/dependencies, fingerprint/одноразовое подтверждение; старый прямой POST из списка не должен запускать деинсталляцию. Purge — только переход в существующий preview, затем отдельное подтверждение и план D05. Никаких write по GET, JS-only защит или обхода ACL. Не смешивать upgrade, disable, uninstall и purge.
- Сверить capability всех обнаруживаемых аддонов и применимые lifecycle callbacks, включая уже реализованные шесть владельцев D05. Унифицировать отображение, а не безусловно разрешать удаление: неподдерживаемые операции неактивны/не показаны с понятной причиной в диагностике; поддерживаемые — через owner policies. Отдельно отметить disabled vs uninstalled/installed, если состояние доказуемо. Не добавлять универсальное удаление таблиц.
- Версионирование: отличать текущую версию исходников (manifest), последнюю подтверждённую установленную/применённую версию и schema revision, если owner достоверно предоставляет её. Не придумывать установленную версию по manifest. Показывать неизвестное состояние и необходимость штатной проверки/обновления; единый Update-вход только для поддерживаемых owner upgrade, без обязательной повторной установки или глобального запуска callbacks. Сверить изменённые функциональные аддоны в этой поставке и повысить версии согласно существующей политике; не bump неизменённых ради синхронных номеров, не обещать проверку полноты uploaded files по номеру версии. Не переписывать ACS/ATF migration registry.

#### 04.4 — D06/D09: изменение окружения

Сохранить в существующем подходящем owner/Core storage минимальный подтверждённый snapshot окружения: MyBB version/version_code, AF version, установленные аддоны и доступные реальные versions/schema revisions, web PHP и отдельно подтверждённый worker PHP (unknown, если нет evidence), DB vendor/version, engines применимых таблиц. Различать наблюдаемое состояние, последнее успешно проверенное и незавершённое обслуживание; хранить этап/результат, не затирать baseline при частичном отказе. Первичная установка, upgrade/downgrade, та же версия с изменившейся схемой/восстановленной БД, повторный deploy, неизвестное состояние. Не утверждать факт переустановки одинаковой версии без наблюдаемого evidence. Не читать тяжёлую схему на публичном запросе; trigger штатное ACP обслуживание после изменения/реактивации, лёгкая защита runtime при несовместимости по существующему contract; предусмотреть ручной read-only повтор. Не перехватывать MyBB installer и не изменять MyBB core; если AF не исполняется в штатном MyBB upgrader, предупреждать при первой доступной ACP операции до AF writes, а в документации — до начала обновления MyBB.

Проверять только установленные компоненты: owner manifests и schema/migration health, таблицы/поля/индексы, template ownership/пользовательские изменения, scheduler ids/flags/files, routes ACP/XMLHTTP/public, CSS/JS/fonts/media, dependency/ACL/языки. Файлы и схемы сверять через существующие диагностики. Несовместимость одного владельца — локальный fail-closed для зависимых writes до расходов с сохранением данных и независимой работы; не выключать все аддоны, не запускать все установщики. Не заявлять общую поддержку произвольной версии MyBB или MariaDB: непроверенные комбинации unknown/unsupported с диагностикой.

#### 04.5 — D07/D08: подготовка InnoDB

Переиспользовать ATF 0.49.45 (template-storage.php, admin-template-storage.php, существующие checks и ACP lifecycle). Нужные таблицы по owner contract, реальный prefix; ATF templates/templatesets/ownership — фактический список из его helper. Другие таблицы только при доказанной транзакционной необходимости, не глобальная конвертация, не изменение default_storage_engine. Различить отсутствующую таблицу для штатного install, MyISAM→InnoDB и unknown/unsupported engine; проверять поддержку, privileges, пространство/metadata locks насколько доступно; неопределённость не выдавать за готовность. Не выполнять DDL на frontend, GET, обычной диагностике или из background без авторизации. Только штатное ACP действие после проверки прав и плана; сохранить существующее атомарное владение ATF и последовательность install/update/disable, не запускать lease writes до проверки. Не конвертировать InnoDB обратно. ALTER TABLE может implicit commit и блокировать таблицу; выполнять по таблицам, после каждой проверять engine/schema, безопасно возобновлять с актуального состояния, не обещать общий transaction rollback DDL.

Показывать модальный диалог или доступный отдельный confirm screen только при реально требуемой конвертации; имя аддона/причина, конкретные таблицы, текущий/целевой engine, временная блокировка/окно обслуживания, копия БД и подтверждение её создания, Cancel/Continue. Preview/cancel без writes; серверная проверка POST/CSRF/ACP права, актуальность fingerprint, operation state и lock, подтверждение копии. Не считать аттестацию проверенной резервной копией. При всех InnoDB не требовать дополнительного migration confirm. Не оставлять второй legacy путь DDL в обход предупреждения; не ослаблять ранее действующие guards. Автоматическое исполнение после согласия, не требовать ручной SQL. Отказ/частичный успех — таблица, этап, код и безопасное повторение, сохранение исходного и проверенного состояния.

#### 04.6 — D10: обновление и откат

Инструкция до обновления MyBB: согласованный дамп DB, файлы MyBB+AF+аддонов, config, media, tasks, версии и проверка восстановления на копии. При обнаружении downgrade предупреждать о возможном несоответствии schema; разрешать безопасную работу только известных совместимых поверхностей, несовместимые writes fail-closed. Не уменьшать schema versions, не удалять новые поля/строки, не возвращать InnoDB в MyISAM, не восстанавливать чужую/неизвестную копию. Различать rollback только файлов с совместимой схемой, восстановление согласованного снимка и частичный failed upgrade/DDL. При несогласованности остановить зависимые writers, сохранить новые данные и выдать пошаговую процедуру восстановления; не стирать последующие покупки/историю. AF не управляет MyBB core upgrader; не добавлять автоматический downgrade MyBB. При восстановлении старой DB с MyISAM фактически повторить проверку и авторизованный план, не полагаться на прежний version snapshot.

#### 04.7 — Приёмка, регрессии и DoD

Сохранить MNT-UAT-01–10 с COMPLETE-02/03. Дополнить сценариями: MNT-UAT-01/10 — clean install, MyBB 1.8.40→1.8.41 с AF/ATF и custom templates; сверить сохранность InnoDB; восстановленная MyISAM DB, повторная подготовка, частичный ALTER/недостаточные DB grants, отмена, stale fingerprint, отсутствие повторной DDL, rollback files при совместимой схеме, несовместимый downgrade, согласованный restore, сохранность IDs/покупок/шаблонов/ledger. UAT-04/08 — ACP RU/EN, enabled/disabled/unknown/unsupported, подтверждение Uninstall и его отмена, forged direct POST/CSRF/ACL, Purge preview без writes, Update отдельное действие, доступность с клавиатуры. UAT-03/05/07 — owner routing/native hooks, assets, языки, scheduler, отсутствие глобального отключения при локальной проблеме. UAT-06/10 — коррекция доказанной связи и сохранение неоднозначных строк, расходованная доля, последующие выдачи, независимые покупки, pinned ACS, replay/recovery/rollback и недоказанная связь. UAT-09 — сопоставимые замеры COMPLETE-03 и отсутствие тяжёлого аудита/DDL на frontend.

Правила AGENTS.md: статические проверки в разрешённом объёме; функциональные, DB, UI, performance и destructive test только на явно разрешённой изолированной копии, при отсутствии доступа/разрешения NOT_RUN/BLOCKED_ENVIRONMENT. Не выполнять миграции, Repair/Purge, обновление MyBB или выкладку на WARP. Не изменять MyBB Core, ACS/ATF игровые/Studio features, public IDs, контракты или schema migrations вне явно согласованного scope. Новые схемы/изменение доверенных receipts требуют отдельного согласования; параллельные work сохранять. Один branch, один PR, без автоматического merge; продолжать dependency-ready этапы, не завершать после промежуточного коммита.

DoD: все применимые AF-MNT-01–09/APF-RECOVERY/D01–D10 с evidence, остатки D01 и безопасный lifecycle/ACP закрыты; protected категории остаются под защитой; update/rollback диагностика и совместимость доказаны; пользовательская/экономическая история сохранена. Обновить Roadmap, Core документацию, непосредственно затронутые README/INTEGRATIONS и контракты, инструкции upgrade/recovery и матрицу. Отчёт по 04.1–04.7 с base/main/final SHA, коммитами, статусами, проверками и фактическими ограничениями. IMPLEMENTED/AWAITING_MANUAL_ACCEPTANCE только если нет обязательного пробела исходников; PARTIAL/BLOCKED при конкретном остатке; ACCEPTED только после подтверждения всей применимой матрицы владельцем, rollback и измерений. Не считать невыполненные сценарии PASS.

#### Результат реализации COMPLETE-04

**IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE.** Старт после #1369 с main [56af7fe6](https://github.com/CaptainPaws/mybb-advancedfunctionality/commit/56af7fe6a43a472cecf858ca4ee5c2beb3018ff7). Контрольная точка #1368 сохраняется в истории. При сверке учтены возобновление ACS из #1366, восстановление ATF из #1367, автоматическая подготовка из #1368 и появившийся в #1370 нативный ACP bridge FontAwesome. Реализация в ветке af-mnt-complete-04. ACP bridge ждёт доступного Core и учитывает enabled аддона. Его удаление заблокировано при активном нативном плагине. Уточнение D01 и оставшиеся исходники D09 включены в [PR #1372](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1372). Сверены изменения ATF из #1373.

| Этап | Реализация и evidence | Проверки | Остаток | Статус |
|---|---|---|---|---|
| 04.1 | Целевая сверка прежних findings и владельцев. Результаты ниже. | Исходники и история | Владельческая приёмка | IMPLEMENTED |
| 04.2 | Inventory фиксирует доказанную историческую связь Shop в архивируемой записи сверки с отменой. Используются оригинальные receipt и order line, owner lock и транзакция. | PHP lint | Владельческая приёмка MNT-UAT-15. Неоднозначные строки сохраняются по окончательному решению D01. | IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE |
| 04.3 | Общая таблица и меню ACP. Enable/Disable, разрешённый Update, подтверждение Uninstall и отдельный Purge. Проверенные версии установки и диагностика неподдерживаемых операций. | PHP lint, статическая сверка маршрутов | UAT-14 и приёмка реальных состояний установки аддонов | AWAITING_MANUAL_ACCEPTANCE |
| 04.4 | Core сравнивает MyBB version code, наблюдаемую структуру и среду с baseline. Использует владельческие проверки ACS, ATF, Shop, Inventory и заявленные точки интеграции. | PHP lint | Исполнение маршрутов, ACL разных ролей, пользовательские шаблоны и доставка ресурсов требуют приёмки. PHP воркера показывается по свежему доказательству, иначе UNKNOWN. | IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE |
| 04.5 | Владелец ATF готовит реальный перечень таблиц после подтверждения копии и актуального плана. Права, движки, поддержка InnoDB, обязательный индекс AUTO_INCREMENT, ограниченное ожидание metadata locks и проверка каждой таблицы. | PHP lint, статическая трассировка ALTER | UAT-12. Свободное место и будущие блокировки проверяет оператор. | AWAITING_MANUAL_ACCEPTANCE |
| 04.6 | Снимок до обновления, сообщение при откате, различия движков и схемы, журнал частичного обслуживания и повтор владельческой операции. | PHP lint | UAT-13. Полный откат, совместимость владельцев и восстановление поздних покупок проверяет владелец. | AWAITING_MANUAL_ACCEPTANCE |
| 04.7 | Дополнена матрица, обновлены контракты, инструкции и политика версий. | Git и PHP lint | Функциональность, DB, UI и performance не запускались. Отсутствие frontend DDL на всей матрице подлежит проверке владельцем. | AWAITING_MANUAL_ACCEPTANCE |

| Finding | Владелец и evidence | Остаток / регрессия | Статус |
|---|---|---|---|
| AF-MNT-01 | Core, AccountSwitcher, BuddyList, Gallery, PostCounter, Wanted, Balance. Сохранились владельческие deactivate и проверка aliases из #1356. | MNT-UAT-01/03/08/14 | ALREADY_RESOLVED |
| APF-RECOVERY | APF и ATF. Штатный install вызывает APF activate, патчи сверяются с резервированием шаблона ATF. | MNT-UAT-01/02/05/14 | ALREADY_RESOLVED |
| AF-MNT-02 | PostCounter, SmartUrlTitles; фильтр меток, подтверждённое назначение и TLS из 1e3ac5ba. | MNT-UAT-08 | ALREADY_RESOLVED |
| AF-MNT-03 | Core; request-local discovery, owner routing XMLHTTP и theme caches из #1356/#1361. Новый аудит выполняется в ACP. DDL CSS registry отложен до обслуживания, диагностика CSS читает существующие записи. | MNT-UAT-03/05/09, сопоставимые замеры. DDL CharacterWorkflow выполняется в штатном install/update; при старой схеме зависимые действия требуют подготовки. | AWAITING_MANUAL_ACCEPTANCE |
| AF-MNT-04 | Shop, Inventory, Balance, Appearance, ACS, CharacterSheets, KB, Wanted, ThreadFields и Editor; существующие capability guards и адаптеры. | MNT-UAT-03/04/06/11, владельческие fallbacks | ALREADY_RESOLVED |
| AF-MNT-05 | Inventory/Appearance Legacy Repair, Shop owner API и AAM/AF Task Manager. Новый архив сверки не меняет исходные receipts. | MNT-UAT-06/07/10/15, приёмка защиты неоднозначных записей | IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE |
| AF-MNT-06 | KB/CS D02, ARPG D03, ATF legacy lease D04; ElementTheme применяет актуальную политику Canvas. | MNT-UAT-02/05/06/10 | ALREADY_RESOLVED |
| AF-MNT-07 | Core и затронутые владельцы. Сохранены канонические RU/EN секции, contextual delivery и старые blacklist. | MNT-UAT-03/05/07/14 | AWAITING_MANUAL_ACCEPTANCE |
| AF-MNT-08 | APUI/Appearance, IndexRedirect, JSBundle и FastNews. Сохранены установленные ID и маршруты. | MNT-UAT-03/05/09 и PHP воркеры | ALREADY_RESOLVED |
| AF-MNT-09 | Core, Gallery, APUI, APF, Appearance, FontAwesome, FakeOnline. Используются legacy D05 owners и отдельная подтверждаемая деинсталляция. | MNT-UAT-01/04/07/10/14 | AWAITING_MANUAL_ACCEPTANCE |

| Решение | Статус | Evidence / остаток |
|---|---|---|
| D01 | IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE | Доказанная коррекция сверки, транзакционный архив, повтор, отмена. Неоднозначная история сохраняется по решению владельца. |
| D02 | ALREADY_RESOLVED | Flat для новых вариантов; legacy percent сохраняется. |
| D03 | ALREADY_RESOLVED | Действующий ARPG Integration Contract. |
| D04 | ALREADY_RESOLVED | Одна транзакция на отдельный ATF lease. |
| D05 | AWAITING_MANUAL_ACCEPTANCE | Подтверждаемый Uninstall и существующий отдельный Purge. |
| D06 | AWAITING_MANUAL_ACCEPTANCE | Сравнение version code и структуры, baseline и pending. Возврат и БД, и локальной отметки может скрыть предыдущую версию. |
| D07 | AWAITING_MANUAL_ACCEPTANCE | Подготовка ограниченного scope ATF и per-table read-back. |
| D08 | AWAITING_MANUAL_ACCEPTANCE | Предупреждение с показом таблиц, backup attestation и отменой. |
| D09 | IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE | Схемные и транзакционные требования владельцев, контроллеры и ACL, ресурсы, язык, задачи, версии и доказательства PHP. Неполное наблюдение остаётся PARTIAL/UNKNOWN. Функциональная совместимость проверяется владельцем. |
| D10 | AWAITING_MANUAL_ACCEPTANCE | Диагностика отката, подтверждение нового baseline после сверки, подготовка согласованного снимка и повтор прерванной операции. |

#### Дополнение к MNT-UAT после COMPLETE-04

MNT-UAT-01–10 и дополнения COMPLETE-02/03 выполняются полностью. Все сценарии ниже — **NOT_RUN / BLOCKED_ENVIRONMENT**. Нужна разрешённая изолированная копия с MyBB 1.8.40 и 1.8.41, веб-PHP 8.5.12, применимыми PHP 8.1 workers и MySQL 8.0.46. Зафиксируйте снимок, серверную конфигурацию, UID, права, часы запуска и результат отдельно для каждого прогона.

| ID | Действия на копии | Ожидаемый результат |
|---|---|---|
| MNT-UAT-11 | Проверить 1.8.40 в ACP, записать baseline и снять согласованный снимок. С активным AF/ATF и пользовательскими шаблонами выполнить штатный переход 1.8.40 → 1.8.41. Открыть диагностику до обслуживания владельцев. Сверить schema, CSS/JS, ACP/frontend/XMLHTTP, права и задачи. | Обнаружено обновление. InnoDB, права, медиа, изменённые пользователем темы, task IDs, nextrun и флаги сохранены. Проблемный владелец показывает свою причину, независимые владельцы продолжают работу. |
| MNT-UAT-12 | На восстановленной MyISAM копии открыть ATF Enable/Update/Disable, отменить план и сравнить движки. Повторить с копией и согласием. В отдельных прогонах отозвать нужный grant, изменить движок после preview, оставить неизвестный или иной движок, прервать после первого ALTER и повторить. | Preview и Cancel не конвертируют БД. Принятый план конвертирует только фактический owner scope. Отказ покажет таблицу и причину. Успешно подготовленные таблицы не конвертируются повторно. Обычный frontend не вызывает подготовку. |
| MNT-UAT-13 | На копии проверить совместимый и несовместимый возврат файлов MyBB, затем восстановление согласованной пары. После исходного снимка создать новую покупку и пользовательские данные. Проверить повтор обслуживания и новую проверку baseline. | Обнаружен rollback при наличии более новой контрольной записи. При конфликте показана нужная структура. Повтор использует оставшиеся шаги. Новые данные сохранены для сверки и не заменяются автоматически старой копией. |
| MNT-UAT-14 | Проверить список всех аддонов в RU/EN, стандартной ACP-теме, с клавиатурой и на 390 px. Выполнить Enable/Disable и отдельный Update. Открыть Uninstall и Cancel. Отправить старую форму без подтверждения, затем использовать неверный CSRF, ограниченный ACP, устаревший план и активную зависимость. Открыть Purge и вернуться, сравнить данные. | Форма строки не выполняет Uninstall без актуального предпросмотра. Видны фокус и причины блокировок. Purge превью сохраняет данные и остаётся за отдельным правом. |
| MNT-UAT-15 | В сверке сравнить одну действующую receipt с ошибочным кандидатом, независимые оплаченные заказы, отсутствующую receipt, расходованную долю, новую выдачу, активный ACS reserve и два экземпляра с неизвестным происхождением. Повторить apply, lookup, replay и восстановление. | Корректируется доказанная связь отчёта, повтор возвращает архив, отмена отзывается в журнале. Неопределённое происхождение остаётся без записи. Shop/ACS возвращают неизменённые receipts и не повторяют выдачу или списание. Строки без доказанной причинности остаются без изменений. |

**Дополнение D09 к MNT-UAT-11/14.** На разрешённой копии сравнить отключённый аддон с существующим ACP-контроллером, недоступный файл контроллера, ограниченную роль ACP и отсутствующую зависимость отдельной функции. Отдельно проверить обязательный файл CSS/JS и условный ресурс при выключенной функции. Проверить несовпавший PK/unique key, прежний ACS registry, таблицу ATF на MyISAM и зависимое хранилище с недоступной метаинформацией. При просмотре сохраняются все данные и схемы. При POST результат сохраняется отдельно, а прежний структурный baseline остаётся при неполном либо неуспешном результате. Сравнить свежее подтверждение штатного планировщика ATF, просроченное подтверждение и ручной запуск ACP. Только штатный heartbeat текущего задания подтверждает PHP воркера. Результат — **NOT_RUN / BLOCKED_ENVIRONMENT**.

**MNT-UAT-09.** Сравнить исходный main и итоговый кандидат на одинаковой копии. Для index.php, showthread.php, shop.php, inventory.php, charactersheets.php, native XMLHTTP, AF XMLHTTP и AJAX modal собрать SQL count, медиану и диапазон времени, peak memory, CSS/JS count и bytes. У XMLHTTP записать загруженных владельцев, у HTML — число проходов. Проверить отсутствие вызовов AF environment audit и подготовки ATF table storage на обычных страницах. Измерения **NOT_VERIFIED**.

[Обновление, снимок, повтор и откат](ARCHITECTURE.md#обновление-mybb-и-восстановление) · [Коррекция исторической связи](addons/advancedinventory/INTEGRATIONS.md#коррекция-исторической-связи-shop).


### AA-COMPLETE-01

**P1 · PARTIAL.** Старт с `2d807c62f5381b592e36f50def81ba5b9563c49c`, после контрольного `f1e5b7f750181f9ee44d9608b30169ed86535a8f`. AdvancedAppearance 1.7.0. [Матрица поверхностей и AA-UAT-01–18](addons/advancedappearance/INTEGRATIONS.md) · [штатное обновление](addons/advancedappearance/README.md#штатное-обновление).

| Этап | Реализовано | Проверено | Остаток | Статус |
| --- | --- | --- | --- | --- |
| AA-01 | Матрица четырёх действующих поверхностей и их контрактов | Реестры и render adapters | Проверка соответствия каждой зоны на установке | AWAITING_MANUAL_ACCEPTANCE |
| AA-02 | Раздельные миниатюры, доступность, общий редактор, состояния слотов, локализация его собственных контролов | Синтаксис PHP/JS | Поставщики сохраняют свою локализацию; ширины и клавиатура ожидают проверки | AWAITING_MANUAL_ACCEPTANCE |
| AA-03 | Постбит сохраняет реестры и композицию; политика применяется и к аватарам, и к настройкам подписи | Статическая сверка | Аватары, фоновые слои, ASB и preview требуется сверить на форуме | AWAITING_MANUAL_ACCEPTANCE |
| AA-04 | Детализация профиля, включая рамку аватара, APUI статистику, инфобокс, вкладки и подпись | Селекторы сверены с render adapters | Каскад и изоляция с установленными пользовательскими шаблонами | AWAITING_MANUAL_ACCEPTANCE |
| AA-05 | Области листа по действующим шаблонам, общий фрагмент, образцы DnD/ARPG | PHP lint и сверка контрактов CS | Предусмотрены карточки инвентаря, обычные слоты экипировки и кнопки summary. Специализированные боевые кнопки и отдельные окна экипировки ещё не имеют собственных контролов; lazy/modal/iframe требуют проверки | PARTIAL |
| AA-06 | Тема посетителя использует реальные карточки, темы, хлебные крошки, пагинацию и разрешённые кнопки | Сверка ATF templates и lifecycle hooks | Сочетания системных подложек, опубликованных семейств и персональных настроек | AWAITING_MANUAL_ACCEPTANCE |
| AA-07 | Общая проверка policy и effect budget, задержки предпросмотра, защита от записи устаревшей ревизии, восстановление копии | PHP/JS syntax; просмотр путей сохранения | Полная визуальная сверка и сетевые сценарии | AWAITING_MANUAL_ACCEPTANCE |
| AA-08 | Ёмкости и карточки, доступ к системному сбросу, проверка прав каталога | Сверка существующего owner API | Покупки, recovery и исторические данные на изолированной копии | AWAITING_MANUAL_ACCEPTANCE |
| AA-09 | PID snapshot, UOW и ACL автора сохранены; runtime учитывает отсутствие Gallery при выводе аватара | Сверка вызовов | Native flow и AdvancedEditor требуют ручной приёмки | AWAITING_MANUAL_ACCEPTANCE |
| AA-10 | Согласование с ATF policy, Gallery delivery, AE fonts, APUI/ASB и CS | Статическая сверка | Приёмка интеграций, политик и семейств на установке | AWAITING_MANUAL_ACCEPTANCE |
| AA-11 | Frontend DDL удалён, есть диагностика старой схемы; используется штатный ACP ACL и batch preload медиа | PHP lint и сверка маршрутов | Производительность на 2 CPU / 4 GB не измерялась | AWAITING_MANUAL_ACCEPTANCE |
| AA-12 | Обновлены инструкции, контракты и матрицы приёмки | Статические проверки и проверка ссылок на матрицу | AA-UAT-01–18 ожидают владельческой проверки (NOT_RUN) | BLOCKED_ENVIRONMENT |


### AA-COMPLETE-02

**P1 · IMPLEMENTED / AWAITING_MANUAL_ACCEPTANCE.** База `b10fb99e06af9fe6a4f523534fad47a55cbe43ba`. AdvancedAppearance 1.8.0, CharacterSheets 1.0.2. Остаток AA-05 закрыт для существующих владельческих интерфейсов. Полноценная ACS-сессия остаётся отдельной поверхностью. [Матрица компонентов и приёмки](addons/advancedappearance/INTEGRATIONS.md#остаток-aa-05-в-aa-complete-02).

| Этап | Результат | Проверки | Остаток | Статус |
| --- | --- | --- | --- | --- |
| AA-02-A | Сверены DnD/ARPG, встроенный арсенал, рабочая подсказка и standalone ACS | Проверены точки вывода и владельцы по исходникам | Воспроизвести контексты на стенде | AWAITING_MANUAL_ACCEPTANCE |
| AA-02-B | Выбор активного оружия получил локальные декоративные свойства | Сверены атрибут действия и исключения состояний | Отдельные Attack/Defense существуют в ACS, а не в листе | AWAITING_MANUAL_ACCEPTANCE |
| AA-02-C | Добавлены редактор, панель выбора, информация, фильтры и кнопки, подсказка и окно быстрого слота | Сверены разметка владельцев и compiler | Сравнить рендер на установленном форуме | AWAITING_MANUAL_ACCEPTANCE |
| AA-02-D | Новые зоны ограничены корнем листа, вложенный арсенал проверяется по owner UID | Сверены fragment и Arsenal mount | Lazy/AJAX/iframe, повторное открытие и несколько листов | AWAITING_MANUAL_ACCEPTANCE |
| AA-02-E | Реестр V2, общий редактор, безопасные DnD/ARPG образцы, локализованные зоны | PHP/JS syntax | Фокус, мобильная раскладка и паритет | AWAITING_MANUAL_ACCEPTANCE |
| AA-02-F | Данные, права и системные состояния сохраняются. Рабочие зоны Inventory зависят от доступности поставщика | Сверены owner contract, готовность поставщика и selector guards | Смена провайдеров и ATF policy на стенде | AWAITING_MANUAL_ACCEPTANCE |
| AA-02-G | Проверены прямые интеграции AA-COMPLETE-01. Исправлен вызов списка слотов при отключённом Inventory | Статическая сверка; diff и lint | Регрессионная приёмка ожидается | AWAITING_MANUAL_ACCEPTANCE |
| AA-02-H | Обновлены матрицы, версии и инструкция штатного Update | Проверка изменений документации | AA-UAT-01–18, включая дополнения — NOT_RUN, нужна разрешённая изолированная установка | BLOCKED_ENVIRONMENT |

### AF-POST-SYNC-01 — AJAX Post Synchronization

**PARTIAL · OWNER_ACCEPTANCE_PENDING / NOT_VERIFIED.** Базовая синхронизация проверена на локальной MyBB. Installed-сценарии и полнота игровых представлений указаны в UAT.

| Этап | Результат |
|---|---|
| 01.A — аудит | Force Refresh, MyBB 1.8.41, конвейер AF и owner contracts описаны в контракте. |
| 01.B — core contract | События и провайдеры v1. |
| 01.C — native Quick Reply / Quick Edit | Адаптеры штатных подтверждений MyBB. |
| 01.D — fragment rendering | Встроенный renderer APC, ATF и APUI сохраняют размещение. |
| 01.E — secure data delivery | Ограниченный XMLHTTP route, session/CSRF/ACL и fail-closed. |
| 01.F — DOM synchronization | Поля по области и сущности, последовательное применение и повтор чтения. |
| 01.G — основные интеграции | MyBB postnum, APC, APUI, Balance и AdvancedEditor. Installed UAT требуется. |
| 01.H — игровые интеграции | ACHRON и подтверждённая ACS квитанция. Installed ACS/APETS/Inventory UAT зависит от действующих capability и owner gates. |
| 01.I — матрица | 38 манифестов и независимые компоненты. Статусы по каждому в контракте. |
| 01.J — производительность | Сравнение с Force Refresh на пяти ответах в локальной MyBB опубликовано в контракте. Замеры на данных владельца ожидаются. |
| 01.K — диагностика | Существующий раздел окружения Core и настройка `af_post_sync_enabled`. |
| 01.L — переход | Force Refresh DEPRECATED / RETIREMENT_PENDING. Прежняя настройка сохранена для контролируемого отката. |
| 01.M — тесты и приёмка | OWNER_ACCEPTANCE_PENDING / NOT_VERIFIED для installed production. |

[Контракт, аудит и UAT 01–55](contracts/AF_POST_SYNC_CONTRACT.md)

### AF-POST-SYNC-02 — Force Refresh Retirement

**BLOCKED / OWNER_ACCEPTANCE_PENDING.** Зависит от успешной приёмки AF-POST-SYNC-01 владельцем. [План миграции и удаления](addons/forcerefresh/INTEGRATIONS.md)
