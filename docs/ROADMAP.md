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

### Оставшаяся очередь ACS

| ID / статус | Зависимости | Зона / критерий завершения (ручная проверка владельцем) |
|---|---|---|
| ACS-R3-EQUIPMENT-01-MANUAL AWAITING_MANUAL_ACCEPTANCE | R3-EQUIPMENT-01 реализована | Владелец проверяет два кольца + амулет одновременно, независимые EP-вклады, снятие и CAS замены, legacy позиции/резерв ACS. Не повторять реализацию сетки. |
| ACS-R3-02.1 IMPLEMENTED · installed NOT_VERIFIED | 01.5 | ACS Domain/Application/Infrastructure: pin policy R3 на сессии/encounter/snapshot/Seal/receipt, fail closed unknown version; legacy active/history сохранить. Проверка новой и старой сессий. |
| ACS-R3-02.2 PARTIAL · installed NOT_VERIFIED | 02.1 | Clock/round/roster: 3 AP на персонажа с GM config; 1 AP постоянного питомца; однократный refresh, остаток сгорает, attack/equipment 1 AP, pause/skip/rejoin без refill. Индивидуальные обязательства подготовки и старт засады реализованы; открыт допуск постоянного питомца. |
| ACS-R3-02.3 PARTIAL · installed NOT_VERIFIED | 02.1, 01.5 | CS adapter→EntityService/CapabilityValidator/persistence: pin energy.ep_max и provenance, current ep отдельно в ACS; полный EP однократно в начале новой сессии, остаток между боями, recovery и повторный вход без пополнения; old snapshot без EP не ноль; неверный источник блокирует EP путь. Общий пул зависимого призыва реализован; постоянный питомец ожидает APETS-06. |
| ACS-R3-02.4 PARTIAL · installed NOT_VERIFIED | 02.1–02.3 | Resolver/Seal/Publish/Recovery: единый EP pool, typed costs/effects, virtual preview, durable commit only, insufficient blocks, miss оплачивается, retry без повторного расхода; no auto regen. `on_prepare`/`on_trigger` работают при старте засады; APETS-06 остаётся зависимостью для питомца. |
| ACS-R3-02.5 PARTIAL · installed NOT_VERIFIED | 02.4, Equipment 01 | Inventory/equipment: пересчитать эффективный max из подтверждённого комплекта, clamp current при уменьшении, увеличение не лечит, сумка не даёт вклад; один active weapon, кольца независимы; sealed history неизменна. Боевая и свободная смена и переходы custody реализованы. Внешняя потеря доступа блокирует использование неподтверждённого комплекта. |
| ACS-R3-03.1 IMPLEMENTED · installed NOT_VERIFIED | 02.2, 02.4 | Items/Inventory: квота 5 на группу за раунд и 0 AP для разрешённых расходников. Закреплённый эликсир +30 EP восстанавливает общий пул до максимума через подтверждённый расход Inventory. |
| ACS-R3-03.2 PENDING | 02.4, 03.1 | Clock/Session: два short rests на группу/сессию, 25% HP/EP half_up, pool хозяина один раз; GM full rest, квоту не обновляет; вне active/paused/preparing, no dead revive/terminated reward, receipt. |
| ACS-R3-04.1 PENDING | 02.1, 03.1 | KB/Effects: единый canonical status identity разных источников, version/provenance/scope, stack cap/refresh=max, one tick/decrement, cleanse/dispel, legacy совместимость. |
| ACS-R3-04.2 PENDING | 04.1 | KB/Effects: stronger replacement по pinned policy; слабее или равно сохраняет действующий эффект; сильнее использует свои длительность и стаки, unknown blocks, replay deterministic. |
| ACS-R3-04.3 PENDING | 04.1 | Damage/Effects: per_target/shared_pool, component absorbs после DEF/RES, true bypass, priority→FIFO→ID, restore без сброса срока, fixed target order. |
| ACS-R3-04.4 PENDING | 04.1, 04.3 | Cleanup combat scope при выходе/finish/terminate; session/persistent только по контракту; source-bound прекращается, autonomous живёт по KB, 0 HP прекращает upkeep. |
| ACS-R3-05.1 PENDING | 02.2, 02.4, 04.1 | Reaction/Control: 1 право на entity/round, первый подходящий phase/priority/time/ID; check live control даже внутри Seal, пропуск бесплатно, EP cost/no AP, no chain. |
| ACS-R3-05.2 PENDING | 05.1 | KB/Resolver: право только из разрешённого источника, отдельная реакция, без AP, EP по KB, target attacker, собственный pinned result, check range/control/payment/right, no ordinary reaction chain. |
| ACS-R3-05.3 PENDING | 05.1 | Spatial/Cover/Awareness: один intercept одиночной атаки, actual target same tape с новой защитой, исходное укрытие не переносится; Speed не даёт AP/поиск, movement 1 AP, LoE/visibility/range раздельно. |
| ACS-R3-06.1 PENDING | 02.2, 04.4, 05.3 | Participation/EndCondition: surrender 0, escape 1 и формула R3, group retreat 1 AP initiator с partial outcome, capture 1, rejoin без refill; incapacitated≠dead, pending_resolution/GM receipt, terminated без наград. |
| ACS-R3-06.2 PENDING | 06.1 | Отдельное действие за 1 AP по допустимой недееспособной цели в непосредственном контакте, policy/ACL, dead лишь подтверждённым сюжетным переходом, replay без дубля. |
| ACS-R3-07.1 PENDING | 02.1; APETS-01, интеграционная готовность APETS-02–05 | AdvancedPets — владелец; KB arpg_pet pin Bestiary; экземпляр с ID/UID/progress/version; питомник 0→100% за 8ч, materialize, snack через Inventory receipt; expedition independent, PermanentPetSource read/choices. Не создавать параллельную коллекцию. |
| ACS-R3-07.2 PENDING | 07.1, 02.2, 02.4, APETS-06 | Collection↔ACS reserve pet_id + unique character slot/CAS, HP≥50%, summon 1 AP хозяина, N+1 1 AP питомца, common quota/own reaction; зависимый summon использует AP/EP хозяина. |
| ACS-R3-07.3 PENDING | 07.2, 04.4, 06.1, реализация APETS-07 | Возврат/отзыв/finish/terminate с pinned HP/owner receipt, unknown quarantine, recall N+2 в том же encounter; другой бой после global release, питомник без лечения in combat, no EP хозяина при incapacitated/dead. |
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

[Спецификация](addons/advancedpets/README.md) · [Интеграции](addons/advancedpets/INTEGRATIONS.md) · [Roadmap](addons/advancedpets/ROADMAP.md). Самостоятельная очередь по R3-D05 / PET-01. Обычные бои ACS продолжаются независимо от коллекции.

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
| AA-COMPLETE PENDING | P1; после применимого AF-MNT-05 и сверки ATF/APF | [AdvancedAppearance](addons/advancedappearance/README.md) и [интеграции](addons/advancedappearance/INTEGRATIONS.md): сверить существующий конструктор постбита, остальные вкладки, пресеты и назначения, маски, поверхности, ресурсы, предпросмотр, права, Shop/Inventory slots, APUI/APF/AET/ASB/AE. Завершить недостающее по утверждённым контрактам, сохранить существующее оформление и грань системного ATF / персонального AA. Составить детальную очередь после инвентаризации реальной готовности, без второго Studio или хранилища. |
| AW-UI / ACH-UI PENDING | P1; ATF Visual API, существующие владельцы | [AdvancedWanted](addons/advancedwanted/README.md) и [AdvancedCharacters](addons/advancedcharacters/README.md): совместный визуальный шаблон каталога, карточек, фильтров, навигации, состояний, пустых списков и адаптива с отдельными данными/действиями владельцев. Переиспользовать общие ATF токены, рамки и зарегистрированные компоненты, не дублировать логику, не менять анкеты и ACL. Макет и конкретные поля согласовать перед редизайном. |
| ASB-ENHANCE PENDING | P1; existing ASB, AA/ATF/AE | [AdvancedSignatureBuilder](addons/advancedsignaturebuilder/README.md): улучшить существующий редактор подписи, визуальные композиции, блоки, ссылки, ресурсы, пресеты, предпросмотр постбита и адаптив; проверить ACL, административные ограничения, интеграцию AA, ATF и AdvancedEditor. Перечень редакторов и ресурсные правила согласовать по результату сверки. Не создавать вторую подпись или несвязанный ресурсный каталог. |
| AR-EXT PENDING | P2; existing AdvancedRules, ATF/AE | [AdvancedRules](addons/advancedrules/README.md): две самостоятельные публичные страницы Правила и FAQ, ACP редактор обоих документов, разделы/подразделы и вопросы/ответы, сортировка, навигационный sidebar с якорями, активным пунктом и мобильным режимом. Предпросмотр, черновики/публикация, поиск и сворачиваемые ответы — предложенные возможности для согласования. Сохранить существующие правила, ссылки и ACL; модель хранения и URL согласовать перед реализацией. |

## Новые игровые аддоны — Plotter и Chronology

PENDING: дизайн и реализацию начать после отдельного согласования спецификаций; текущего исходного аддона в реестре 36 manifest нет. Имена/ID ниже рабочие до подтверждения владельцем. Реестр MODULES пополнять только после появления реального manifest.

| ID / статус | Приоритет / зависимость | Границы и критерий направления |
|---|---|---|
| APLOT PENDING | P2; совместное проектирование с ACHRON | AdvancedPlotter — ведение текущего глобального сюжета, сюжетных арок и хронологии значимых событий, связи арок с эпизодами и участниками. Определить права редактирования GM/администрации, видимость публичных/закрытых сюжетов, жизненный цикл, связи и контентные поля. Проекция событий Chronology через согласованные API, без второй базы эпизодов. |
| ACHRON PENDING | P2; совместный контракт APLOT, MyBB threads/posts, игровые участники | AdvancedChronology — единая хронология активных и завершённых эпизодов по игровым датам, фильтры по состоянию, персонажам/сюжетным аркам. Согласовать семантику игровых и реальных дат, диапазоны, параллельные эпизоды, переходы состояния и интеграцию с существующими анкетами/CharacterWorkflow, ACS при необходимости. Сохранять ACL тем и персонажей; не раскрывать закрытые игровые события. |
| ACHRON-CHECKER PENDING | P2; ACHRON, AAM | Episode Checker — мониторинг открытых эпизодов и очередности персонажей, отображение «мой ход» и уведомления при наступлении очереди через Advanced Alerts and Mentions. Предлагается модуль/вкладка AdvancedChronology, не отдельный manifest до архитектурного решения. Согласовать порядок ходов, пропуски, паузы, исключения, GM override, смену участника, редактирование/удаление/перенос постов, контекст AAS и повтор уведомления. Не путать порядок игровых постов с ACS combat rounds. |

AdvancedPets остаётся самостоятельным проектом с действующей очередью APETS-01–14 (см. раздел выше); не переносить его данные в Plotter/Chronology. Новые модули не блокируют Classic, Spatial и завершение Studio. Остальные идеи аддонов отложены до отдельного согласования.

## Общий долг

Исторические findings из [ROADMAP до консолидации](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/ROADMAP.md) — сначала сверить исходники, не считать автоматически существующими. Исторические аудиты доступны на том же immutable revision. Новые результаты не подменяют старые отчёты.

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

**P0 · PENDING.** Одна задача, один пакет реализации, не новая серия рефакторингов. COMPLETE-01 (#1356) и COMPLETE-02 ([#1361](https://github.com/CaptainPaws/mybb-advancedfunctionality/pull/1361)) в `main`; базовая точка [e98becb7](https://github.com/CaptainPaws/mybb-advancedfunctionality/commit/e98becb7db355c87ecba2e587663a4505a029d6e). Начинать с фактического актуального main после слияния этой документации, зафиксировать базовый SHA. Результаты COMPLETE-01/02 выше остаются историческими. Открыты 02.2 (D01) и 02.6 (D05); остальные пять этапов 02.* ожидают приёмки. D01–D05 не пересогласовывать и не менять; ручная/установленная приёмка и производительность ещё не подтверждены.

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
