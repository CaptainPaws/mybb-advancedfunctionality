# ROADMAP AdvancedFunctionality

Актуализация 2026-12-20; срез исходников 2026-12-19: [42065223](https://github.com/CaptainPaws/mybb-advancedfunctionality/commit/4206522321736e5b2433686517d040889628b7e7). MyBB 1.8.41 / PHP 8.5.12 / MySQL 8.0.46, workers — их фактическая версия PHP (возможен 8.1).

## Автономная работа

- [AGENTS.md](../AGENTS.md) обязателен. Начать с [MODULES](MODULES.md) → README и INTEGRATIONS целевого аддона, затем только необходимые контракты и исходники. Не читать всю историю.
- Статусы: PENDING, IN_PROGRESS, IMPLEMENTED (исходники), AWAITING_MANUAL_ACCEPTANCE, ACCEPTED (только подтверждение владельца), BLOCKED (причина). DECISIONS_APPROVED относится к документационным решениям. Merge не означает acceptance. Задачи ниже не переоткрывают реализованную часть; сначала сверять текущий код.
- Выполнять последовательно dependency-ready задачи. Закончить одну, фиксировать отдельный логический commit и статус/пути/ограничения/ручной сценарий здесь; продолжать следующую без ожидания, если нет обязательного gate. При блокере не обходить его, а выбрать независимую разрешённую задачу. Не объявлять частичную реализацию завершённой. Новые per-task reports не создавать.
- Не изменять MyBB core, чужие схемы, контракты, production flags без разрешения. Только разрешённые AGENTS lightweight integrity checks (git diff --check, точечный php -l изменённых PHP при наличии); никаких авто-тестов, fixtures, БД/HTTP/UI прогона, стендов. Ручная приёмка владельцем.

## ACS — AdvancedCombatSystem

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

### Оставшаяся очередь ACS

| ID / статус | Зависимости | Зона / критерий завершения (ручная проверка владельцем) |
|---|---|---|
| ACS-R3-EQUIPMENT-01-MANUAL AWAITING_MANUAL_ACCEPTANCE | R3-EQUIPMENT-01 реализована | Владелец проверяет два кольца + амулет одновременно, независимые EP-вклады, снятие и CAS замены, legacy позиции/резерв ACS. Не повторять реализацию сетки. |
| ACS-R3-02.1 PENDING | 01.5 | ACS Domain/Application/Infrastructure: pin policy R3 на сессии/encounter/snapshot/Seal/receipt, fail closed unknown version; legacy active/history сохранить. Проверка новой и старой сессий. |
| ACS-R3-02.2 PENDING | 02.1 | Clock/round/roster: 3 AP на персонажа с GM config; 1 AP постоянного питомца; однократный refresh, остаток сгорает, attack/equipment 1 AP, pause/skip/rejoin без refill. |
| ACS-R3-02.3 PENDING | 02.1, 01.5 | CS adapter→EntityService/CapabilityValidator/persistence: pin energy.ep_max и provenance, current ep отдельно в ACS; полный EP однократно в начале новой сессии, остаток между боями, recovery и повторный вход без пополнения; old snapshot без EP не ноль; неверный источник блокирует EP путь. |
| ACS-R3-02.4 PENDING | 02.1–02.3 | Resolver/Seal/Publish/Recovery: единый EP pool, typed costs/effects, virtual preview, durable commit only, insufficient blocks, miss оплачивается, retry без повторного расхода; no auto regen. |
| ACS-R3-02.5 PENDING | 02.4, Equipment 01 | Inventory/equipment: пересчитать эффективный max из подтверждённого комплекта, clamp current при уменьшении, увеличение не лечит, сумка не даёт вклад; один active weapon, кольца независимы; sealed history неизменна. |
| ACS-R3-03.1 PENDING | 02.2, 02.4 | Items/Inventory owner: 0 AP, 5 применений на control group/round, reservation+receipt; шестой блок, выполненный неэффективный расход оплачивается, replay без дубля; +30 EP эликсир общий typed effect. |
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

## AdvancedPets — постоянная коллекция

[Спецификация](addons/advancedpets/README.md) · [Интеграции](addons/advancedpets/INTEGRATIONS.md) · [Roadmap](addons/advancedpets/ROADMAP.md). Самостоятельная очередь по R3-D05 / PET-01. Обычные бои ACS продолжаются независимо от коллекции.

## AFE — AdvancedGameEngine / Rust

[Описание AGE](addons/advancedgameengine/README.md) · [Интеграции](addons/advancedgameengine/INTEGRATIONS.md) · [действующие решения](afe/AFE_DESIGN_DECISIONS.md) · [исторический полный план](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/afe/AFE_IMPLEMENTATION_ROADMAP.md). Исходники Rust engine/, PHP addon advancedgameengine/, установленный runtime inc/plugins/advancedfunctionality/engine/ — разные объекты.

### Точка остановки

- AFE-1, 2.01–2.06: Rust foundation, JSON protocol v1, Guard, portable, signed release trust/pipeline и renewal реализованы. Dev/production разделены; допуск fail closed.
- [2.07.3](design/afe/AFE_2_07_3_ACCEPTANCE.md): владелец 8 декабря подтвердил offline signed ZIP и First Run PHP→Rust→PHP, ядро 0.1.0, protocol 1, GLIBC 2.28, 66 мс, Disabled.
- [2.08](design/afe/AFE_2_08_ACCEPTANCE.md): 12/12 основных сценариев ACP management, Portable/Disabled, удаление и reinstall, 59 мс. Это не acceptance online/rollback/maintenance.
- [2.09](design/afe/AFE_2_09_IMPLEMENTATION.md): updater/rollback, journal SWITCH_PENDING/DIAGNOSTIC, discovery, PHP overlay реализованы. **Infrastructure Ready NOT_VERIFIED**: нужна вторая подходящая signed version, online/offline update, rollback, interrupt, negative checks, trust/cron, сохранность installed runtime. Release v0.1.0 по отчёту draft, публикация/ключи — владелец, серверное состояние не проверялось.

### Оставшаяся очередь AFE

| ID / статус | Зависимости | Зона / критерий завершения |
|---|---|---|
| AFE-2.09A BLOCKED: второй подходящий кандидат не найден | 2.09 code IMPLEMENTED | Поиск 20.12.2026: GitHub Releases содержит только draft v0.1.0 (manifest.json, manifest.sig, payload.tar.gz, PHP ZIP), Actions artifacts — только signed-production-47889359376-1 (тот же f3d9bc9). Второй подходящей подписанной версии не обнаружено; приватные локальные ZIP владельца не проверены. В первую очередь проверить наличие такой версии у владельца либо согласовать выпуск новой через существующий production pipeline. Не реализовывать повторно updater/rollback. До установки проверить manifest/signature/trust/ABI/version. |
| AFE-2.09B BLOCKED: signed release + owner | 2.09A | Владелец подтверждает вторую подходящую подписанную version, trust metadata, offline/online update, interrupted resume/rollback/negative, cron discovery, PHP deploy с сохранением runtime. Только затем Infrastructure Ready. |
| AFE-2.10.1 PENDING | 2.09B, agreed TTL/drain | Rust engine/crates: serve + общий Dispatcher, HTTP поверх Unix socket (Axum/Tokio), bounded JSON/protocol v1, local UID/auth, health/readiness/deadline, drain signal, no public listener; без игр. |
| AFE-2.10.2 PENDING | 2.10.1 | Admission lease/identity expiry/revocation, no new work после потери допуска, correlation/drain, сохранить CLI semantics. |
| AFE-2.11.1 PENDING | 2.10, 2.08 | AGE Service transport с тем же DTO, instance/version/Guard/trust, bounded timeout и unknown vs skipped; no silent Portable fallback. |
| AFE-2.11.2 PENDING | 2.11.1 | PHP CLI coordinator, штатный независимый от посещаемости trigger/task, lease refresh и fresh evidence, diagnosis, fail closed. |
| AFE-2.12.1 BLOCKED: host profile | 2.09–2.11; user/system systemd | Managed service один на site UID, user manager/linger или system unit, без root PHP/new Linux users; manual action при нехватке прав. |
| AFE-2.12.2 PENDING | 2.12.1 | Management/Updater stop/drain/restart, проверить активную версию после restart, reversible compatible rollback, manual reboot scenario. |
| AFE-2.13.1 BLOCKED: DB compatibility | 2.09B, 2.05; согласовать MySQL/MariaDB profile | AGE-owned schema/migration ledger, MyBB prefix/connection, несовместимость закрывает writes, resumable без изменения чужих таблиц. |
| AFE-2.13.2 PENDING | 2.13.1 | Repository boundary, schema compatibility upgrade/rollback/partial migration, read-only diagnostic, инструкция owner manual с custom prefix. |
| AFE-2.14.1 PENDING | 2.13, 2.09 | Operation journal, immutable snapshots, lease/fencing token, durable result/recovery; late worker не commit, pure step retry safe. |
| AFE-2.14.2 PENDING | 2.14.1 | Intents/receipts/outbox, bounded MyBB tick, dedupe/ack, crash recovery/drain; инфраструктурная операция, unknown внешние эффекты на сверку. |
| AFE-2.15.1 PENDING | 2.03, 2.14, утверждённый DTO | Capability registry и pinned read adapters KB/CS/Inventory/Balance, auth и version, disabled/missing owner блокирует capability. ACS независим. |
| AFE-2.15.2 PENDING | 2.15.1 | Owner write intents/receipts только через утверждённые API; без контракта read-only, никаких прямых записей. |
| AFE-2.16.1 PENDING | 2.14–2.15 | Game Engine Core: registry modules, session context, pinned snapshots, pure computation/persisted result; общий protocol Portable/Service, одинаковые входы/результат, no silent version change. |
| AFE-2.16.2 PENDING | 2.16.1, 2.12 для Service | Lifecycle/restart/resume, version compatibility, readiness gates, ручное сравнение режимов. |
| AFE-2.17.1 BLOCKED: сценарий владельца | 2.09, 2.12–2.16 | Один минимальный game module, pinned snapshot/result/receipt. Без чужих writes если нет контракта. Питомцы/экспедиции/рейды/ACS port — отдельные specs, не автоматически. |
| AFE-2.17.2 PENDING | 2.17.1, все gates | Owner manual clean install, Guard, signed releases, Portable/Service, update/rollback/recovery, lifecycle DB, выбранный game scenario. Записать конкретные версии/результаты. |

После инфраструктурного gate ветки Service 2.10–12 и DB 2.13–14 независимы по зависимостям. Не выдумывать TTL/drain, host profile, DB compatibility, первый module/DTO, owner contract. Не публиковать ключи и не выполнять production настройки.

## ATF / AFN

Новая работа PR #1287: [Theme Studio roadmap](ATFThemeStudio/ATF_IMPLEMENTATION_ROADMAP.md), [progress](ATFThemeStudio/ATF_IMPLEMENTATION_PROGRESS.md) 03.2–11.1 IN_PROGRESS, 11.2 BLOCKED требует разрешения удаления Legacy, 12.1 BLOCKED требует матриц владельца; не принимать по merge, не включать Production Runtime/Trusted JS; D-05/08/09. Активный процесс отчётов сохранён. VF: Gothic, Grimdark, Fantasy, Cyberpunk, Astral, Minimal; [contract](contracts/ATF_VISUAL_FAMILY_CONTRACT.md). AFN [header composition](contracts/AFN_HEADER_COMPOSITION_CONTRACT.md) и [activity](contracts/AFN_ACTIVITY_STATISTICS_CONTRACT.md).

## Общий долг

Исторические findings из [ROADMAP до консолидации](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/ROADMAP.md) — сначала сверить исходники, не считать автоматически существующими.

| ID | Приоритет и работа |
|---|---|
| AF-MNT-01 | P0 Disable standalone AccountSwitcher, BuddyList, Gallery, PostCounter, Wanted, Balance; owned alias удалён либо безопасен, re-enable. |
| AF-MNT-02 | P1 stored HTML PostCounter whitelist; P2 TLS SmartUrlTitles fail closed и SSRF. |
| AF-MNT-03 | P1 CSS N+1/repeat final delivery, P2 discovery/lang/runtime sync/XMLHTTP owner routing, P3 HTML passes. |
| AF-MNT-04 | P1 capability guards ACS→KB/CS/ATF, CS→Inventory, Shop→Inventory, Wanted→ThreadFields; KB→Characters/AET, AE fonts graceful. |
| AF-MNT-05 | P1 Shop не мигрирует Appearance af_aa_active; P2 Inventory no include migration, AAM task owner, PosterAvatar Disable markers. |
| AF-MNT-06 | P1 Canvas/RAF ElementTheme, Origin Variant percent; P2 ATF atomic lease, ARPG pipeline, Appearance raw URL: сначала решение канона. |
| AF-MNT-07 | P2 dependency policy, RU/EN front/admin, FakeOnline frontend, legacy blacklist Gallery/Inventory/PostCounter/APF/Shop/ForceRefresh/Balance. |
| AF-MNT-08 | P2 APUI apstudio route, IndexRedirect subdir; P3 PHP 8.5 MyLanguage dynamic properties, JSB name/version/globals, fastnews_admin structure, cache schema docs. |
| AF-MNT-09 | P2 uninstall retention Appearance/FA/Gallery/APF/APUI/FakeOnline; не удалять данные без решения владельца. |

Решения автора: JSB identity, uninstall retention, canon conflicts, dependency registry/guards и hard-dependency UX, legacy blacklist, ownership schema af_shop_orders/af_aa_slot_grants/af_aa_active, допустимые языковые форматы. Подробности/evidence — [исторический снимок](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/ROADMAP.md). Не читать все исторические документы для обычной задачи.
