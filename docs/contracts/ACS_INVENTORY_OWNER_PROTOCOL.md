# IC-INV-1 v1 — owner-side protocol (ACS-6.1.1)

Статус: **owner APIs/writers ACS-6.1.3A/B и ограниченная same-writer combat integration ACS-6.2.2 реализованы; production acceptance BLOCKED**. [Writer/Shop/transfer/grant и точные ограничения](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/design/acs/ACS_6_1_3_IMPLEMENTATION.md). [Реализация, поддерживаемые item kinds и проверки](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/design/acs/ACS_6_1_2_IMPLEMENTATION.md). Штатный ACS gateway требует явной server composition и combat recovery; новых HTTP routes и автоматической установки схемы нет.

## Дополнение ACS-6.2.2 — доказанная same-writer participation

**IMPLEMENTED, узкий профиль; production acceptance BLOCKED.** [ACS-6.2.2 implementation](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/design/acs/ACS_6_2_2_IMPLEMENTATION.md) определяет отдельный `participate(reserve|consume|release)` для существующей ACS InnoDB transaction на том же mysqli writer и подтверждённой owner schema. Owner возвращает **provisional** object, не durable receipt до outer COMMIT; не делает BEGIN/COMMIT/ROLLBACK caller work. Внешний результат выдаётся после общего фактического commit Inventory + ACS. MyBB native post остаётся независимым R2 участником; remote owner/другой handle не поддержаны. Это не общий MyBB+ACS transaction protocol.

Standalone APIs/lookup сохраняют прежние semantics. Новый final ACS policy требует own owner, session/controller и отдельный persisted spending grant; view/GM/client flags не дают расхода. Reserve допускает также weapon/arpg_item qty=1, **consume оружия запрещён**. Полный owner guard/version/fingerprint recheck внутри commit закрывает подготовительный gap. Durable reserve в seal не расходует qty; поздний ACS rollback откатывает owner change/receipt. Unknown acknowledgement разрешается существующим ACS terminal lookup с owner receipts; повторного consume нет. Остальной текст ниже сохраняет исходные проектные/исторические ограничения; где он говорит «joinable не реализован», применяется только описанное здесь узкое исключение.

Исходный статус ACS-6.1.1: **CONTRACT PREPARED / runtime BLOCKED**. Это уточнение IC-INV §6 и Architecture §5.5, а не готовый API. Аудит и условия допуска: [ACS-6.1.1](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/design/acs/ACS_6_1_1_IMPLEMENTATION.md). Наличие схемы payload или SQL fixture не разрешает боевой расход. Старые writers не заменены и ещё обходят предлагаемую защиту.

## Authority и формат

AdvancedInventory единолично хранит qty, постоянный uid, экземпляры и глобальную доступность. KB определяет предмет; normalized_item — проверенный сервером pinned KB snapshot, не пользовательский JSON. ACS хранит reservation references, боевой комплект, использование и сессионный custody; mirror не является вторым балансом имущества. Reservation не уменьшает qty и не меняет uid.

[JSON Schema](ACS_INVENTORY_OWNER_REQUEST.schema.json) задаёт замкнутый envelope v1 для шести операций. Это серверный контракт, HTTP route не добавлен. Сигнатуры остаются reserve(key,owner_uid,item_id,qty,session_id,expected_inventory_version), consume(key,reservation_id,qty,expected_version), release(key,reservation_id,reason), transfer(key,item_id,qty,from_uid,to_uid,expected_versions), grant(key,recipient_uid,normalized_item,provenance), lookup(target_operation_key). Для единообразного read envelope lookup имеет собственный request key и payload.target_operation_key; lookup не создаёт receipt и не меняет целевую операцию.

actor.uid получают из authenticated runtime, authorization_ref ссылается на проверяемое серверное решение/делегирование. Это не bearer permission и не флаг validated=true. Проверяются свежие права на owner и конкретную операцию, ACS session/controller и отдельное разрешение расхода, срок/отзыв grants, native forum access и CSRF для HTTP mutations. Scope — system + immutable context_key (для ACS session_id); reserve.session_id обязан совпадать с context_key. Consume/release получают owner/item/session только из reservation и сверяют с текущим scope. Replay/lookup тоже авторизуются: знание key не открывает чужой результат. Session GM и право просмотра Inventory сами по себе не дают расходного права. Непроверенные transport actors не допускаются даже при валидном hash.

Qty — строго JSON integer 1..2147483647, без приведения строк/float/bool, округления и max(1,...). Reserve/consume/transfer используют payload.qty, grant — normalized_item.qty. У release/lookup qty отсутствует: release освобождает весь оставшийся резерв, lookup ничего не расходует. Item/uid соответствуют существующим INT; версии 1..2^53−1, exhaustion блокирует дальнейшую запись. Reservation ID возвращается как десятичная строка BIGINT. Дополнительно проверяются from_uid != to_uid, принадлежность item, JSON validity/canonical KB snapshot, KB hash/version и provenance; JSON Schema проверяет форму, а не эти права и связи. Стандарт JSON Schema считает 1.0 целым математически: parser дополнительно требует runtime integer (PHP is_int), как strict type checker fixture.

payload_hash = SHA-256 UTF-8 canonical JSON всего envelope **без operation_key и payload_hash**. Все object keys ASCII, сортируются bytewise; array order сохранён; пробелы отсутствуют; Unicode и slash не escape-ятся, control characters escape-ятся как JSON; U+2028/U+2029 сохраняются UTF-8 (PHP JSON_UNESCAPED_LINE_TERMINATORS); числа только целые, никаких floats, NaN, дубликатов ключей и скрытой Unicode normalization. snapshot_json — строка точных байтов проверенного KB JSON (не повторно сериализуется для сравнения stack). Actor, scope, operation, schema_version, qty, versions и provenance входят в hash. Авторизация перепроверяется при каждом вызове, authorization_ref не меняют на replay; новый grant не даёт права переписать старый intent. Hash пересчитывает owner, присланный hash без проверки не принимается.

## Состояния и durable result

Owner operations — общий журнал Inventory, не ACS. Глобальный binary/case-sensitive PRIMARY KEY(operation_key); namespaces acs:/shop:/inventory: выдаёт сервер, пользователь не выбирает чужой namespace. Одинаковые key + computed hash + исходный actor/scope возвращают сохранённый результат **до** проверки старых expected versions. Другой hash — IDEMPOTENCY_CONFLICT, исходный receipt неизменен. Сравнивают и canonical intent, чтобы не доверять одному переданному hash.

Одна owner InnoDB transaction на authoritative writer включает operation row, изменение имущества/reservation, versions и terminal result_json. Незавершённый journal insert не коммитится отдельно. Внутреннее executing существует только внутри tx; наружу возвращается только durable receipt после COMMIT. Business rejection (shortage, stale version, invalid state) фиксируется как rejected без изменения имущества. Ошибки аутентификации/формы до начала операции не создают чужих receipts. SQL failure откатывает tx; неизвестный COMMIT не считается rollback.

Receipt v1: schema_version, operation_key, operation_type, payload_hash, actor_uid, scope, status, code, external_ref, item_id, qty, inventory_versions (uid→before/after), reservation (id, remaining_qty, version, status) либо null, result_hash. Для transfer также destination_item_id; для grant — фактический созданный/объединённый item_id. Nullable item/ref/qty у rejected не подменяются фиктивными успехами. result_hash = SHA-256 canonical JSON receipt без result_hash. Stored result неизменен и не пересчитывается из текущего qty; частичное consume имеет собственный receipt, прежний reserve receipt остаётся прежним.

Статусы: reserve=prepared (резерв активен), consume/transfer/grant=committed, release=released, business refusal=rejected. Это **terminal outcome конкретной операции**, prepared не означает расход. Сама reservation: active с remaining_qty>0 → consumed/released с remaining_qty=0; partial consume остаётся active и повышает reservation_version. Release новой key уже terminal reservation возвращает released с code=ALREADY_TERMINAL и qty=0, без изменения versions. Consume terminal либо excessive qty — rejected. Inventory versions увеличиваются ровно на 1 у каждого реально изменённого owner, reservation_version — при изменении reservation. Initial reservation_version=1. No-op и rejected versions не повышают.

lookup читает primary writer и возвращает found + точный проверенный receipt, либо not_found. Недоступная БД/неподтверждённый readback означает unknown/recovery_required на coordinator, никогда not_found. По timeout caller сохраняет key/hash/intent и резерв; сначала lookup, затем при доказанном not_found повторяет **тот же** key/hash/intent. Если прежняя tx ещё выполняется, unique operation key/owner locks сериализуют повтор. Новую key, release по таймауту, новый loot winner и remove_item как fallback запрещены. Receipt и terminal reservation не удаляются при item deletion, session close, uninstall/deactivation или архивировании. GC только по отдельной политике с сохранением dedupe tombstone/lookup; этого PR её не вводит.

## Глобальная доступность и версия

`available_qty = af_advinv_items.qty - SUM(active reservations.remaining_qty)` по item_id **по всем sessions/systems**. Никакого session filter в сумме. Нулевые/отрицательные legacy qty, orphan reservation и отрицательная available — integrity error, не clamp. Не использовать cached reads, read replica или MySQL consistent snapshot, созданный до ожидания locks: после locks — current/locking read.

Предлагается owner guard `af_advinv_owner_state(uid PK, inventory_version)`. Версия owner-wide: меняется при grant/remove/sell/update/equip/metadata/reserve/consume/release/transfer. Это намеренное уточнение предложенного item-level inventory_version в Architecture §5.5: отдельная item version в этом варианте не требуется. Guard сериализует и создание нового stack, когда item row ещё отсутствует. Reserve.expected_inventory_version и transfer.expected_versions.from/to относятся к guards; consume.expected_version — reservation_version. Lookup возвращает сохранённые версии, а не обещание актуальности.

Все writers обязаны участвовать, включая staff/bulk/repair/migrations и CharacterSheets. Уменьшение/продажа/обычный remove/transfer разрешены лишь на qty <= available. Set qty не может опустить owned ниже reserved. Full delete запрещён при active reservation; чистит bindings атомарно только после проверки. При ненулевом reserved запрещены изменение identity/metadata, merge с заменой snapshot, смена owner и изменения постоянных bindings этого stack; также проверяется прежний item заменяемого slot. Более разрешительная equip policy требует отдельного доказательства; здесь выбрана консервативная блокировка. Equip сам не создаёт резерв и не расходует единицу. ACS session loadout/custody не пишут постоянные bindings и не меняют uid.

Consume уменьшает owned и remaining на одинаковое qty, так что чужие резервы сохраняются; при owned=0 требует отсутствия остальных active reservations и выполняет owner cleanup bindings в той же tx. Grant увеличивает qty/создаёт экземпляр, не меняя чужие резервы. Существующий stack matcher uid/entity/subtype/kb_type/kb_key + точный meta_json сохраняют; MD5 служит лишь кандидатом, проверяют реальные bytes, выбирают min(id) при legacy duplicates. При активном резерве нельзя перезаписывать title/icon/meta старого stack: такой grant создаёт отдельный stack либо отклоняется по согласованной policy. Максимальный итог qty — signed INT max, overflow отвергается. Transfer перемещает только свободные единицы, сохраняет source id для чужих reservations, назначает destination через owner matcher, возвращает оба ID. Полная передача/удаление зарезервированной строки запрещены.

## Lock order и transaction boundary

Целевой порядок для **всех** Inventory/Shop/CS mutations:

1. Собрать полный owner set до tx; `INSERT ... ON DUPLICATE KEY UPDATE uid=uid` guard rows по uid ASC и `SELECT ... FOR UPDATE` тех же guards по uid ASC. Отсутствующий recipient не обходится gap lock. Guard содержит только uid/version, не qty.
2. Claim/lock единственную operation_key; replay/hash conflict завершается здесь без новых effects.
3. Если операция включает Shop: cart по id → order по id → Balance rows по uid/currency → appearance grants в стабильном порядке. Inventory-only эти системы не вызывает. Эти locks берутся до item/reservation; Balance и appearance callbacks с независимым COMMIT недопустимы.
4. Inventory items по id ASC (source и destination), reservations по id ASC; binding tables: equipped затем support_slots, внутри uid + slot bytewise. Availability: SELECT id,remaining_qty по item_id/status=active FOR UPDATE, затем сумма в owner code под item lock; это current read, а не прежний consistent snapshot. New stack insert выполняется под owner guard. Bulk сначала собирает **все** owners/items/slots и сортирует, а не захватывает их по порядку HTTP input.
5. Записать mutation, CAS versions, receipt и COMMIT. На writer readback подтвердить outcome при потере acknowledgement.

Для consume/release до tx разрешён read-only discovery owner/item из reservation; после guard всё перечитывается и проверяется, discovery не является authority. Для retry key другого actor/scope сначала read-only authenticated receipt discovery; несовпадающий intent не захватывает произвольный owner из старого результата. Owner API не вызывает ACS и не берёт ACS locks. Будущий ACS caller либо завершает свои tx до owner call, либо доказывает joinable same-connection boundary с порядком ACS locks → owner guards; этот PR ни один вариант не подключает. Никаких SQL locks во время HTTP/native MyBB hooks.

Standalone owner owns BEGIN/COMMIT и отказывает при чужой tx; Shop потребуется явно joinable internal primitive без BEGIN/COMMIT, durable receipt виден лишь после outer COMMIT. Это ещё не реализовано. Нынешний Shop owner advisory lock `af_aa_owner_*` не заменяет guard: checkout сейчас cart→Balance→grant, а Inventory sell item→Balance. Оба пути требуют refactor перед допуском, простое добавление FOR UPDATE небезопасно. Если сохраняется advisory lock, он берётся перед всеми SQL locks у всех участников, по uid ASC, без inverse acquisition; иначе соответствующие Shop/Appearance entry points BLOCKED. DDL/bootstrap/migrations не выполняются внутри owner tx.

Deadlock/lock timeout — rollback **всей** tx и ограниченный retry с тем же key/intent только при доказанном rollback. Неизвестный COMMIT → lookup. Случайные данные/KB snapshot не пересобираются на retry. Продажа с Balance и удаление с Appearance отдельно требуют доказательства joinability/receipt side effects; наличие Inventory receipt не делает внешнюю валюту атомарной.

## Схема и допуск

[SQL proposal fixture](fixtures/ACS_INVENTORY_OWNER_PROPOSAL.sql) создаёт только owner tables и воспроизводимую базовую Inventory таблицу на disposable DB. Она не зарегистрирована в install/activate/ACS migrations. Это проверяемый эскиз, **не production migration**: runtime protocol ещё не доказан writers/locks/fault injection. FK на удаляемый item намеренно отсутствует; terminal receipts/reservations переживают его удаление. Active logical FK проверяет owner под locks.

Допуск требует: миграционный план actual installed schema/engines; полный перевод всех перечисленных writers; authoritative read/write connection, atomic receipt, races двух sessions и reserve-vs-sell/delete/grant/transfer, partial consume/release/replay/hash conflict, rollback/unknown-COMMIT lookup; запрет reset/uninstall при обязательствах; отдельный протокол ACS commit/owner acknowledgement. До этого IC-INV executable operations, боевой расход, loot grant, equipment и custody остаются **BLOCKED**. Схема сама этот статус не снимает.

## ACS-9.1.2B — prepared_reserved_consume.v1 (internal same-writer)

Это узкое расширение existing OwnerProtocol, не обычный delegate/GM consume и не
публичный bearer token. Ordinary reserve/consume/release/lookup сохраняют прежний
AF_ADVINV_OwnerAccess и authenticated request actor.

### Issuance и durable binding

При confirmed prepared publication сам authenticated owner, с действующим
independent inventory_spending_enabled, POST/CSRF и owner/controller/session
rights, вызывает internal bindPreparedReservation. В существующую owner
reservation записываются immutable prepared_binding_json + SHA256. Привязаны:
owner/originating UID, session/encounter/entity/prepared/seal IDs, cost index/key,
qty/item ID/fingerprint, KB definition и ability pin, owner inventory version,
reservation version, исходный reserve receipt, hash prepared contract до receipt
и owner-computed item digest. grant_generation — hash live owner controller ID,
assignment_version/permissions и действующих session roles с role_version/expiry.
Резерв не создаётся заново, owned_qty не меняется. Один reservation имеет одну
неперезаписываемую obligation. Owner receipt/hash сохраняется в prepared contract
в той же ACS transaction. При rollback issuance исчезает вместе с подготовкой.

OwnerProtocol требует AF_ADVINV_PreparedOwnerPolicy. Текущая композиция
AF_ACS_CombatInventoryAccess каждый раз читает реальный owner grant из SQL;
старый receipt не является текущим разрешением. Disable spending, controller
reassignment/revocation, role expiry/revision или смена grant generation запрещают
будущий consume. Owner-only issuance исключает выдачу такого разрешения обычным
боевым делегатом или GM. Возврат старых прав из receipt и automatic refresh старой
obligation не допускаются; новая generation требует новой подготовки.

### Trigger authority и mutation

Internal lookupPreparedConsume / preparedConsumptionEvidence /
participatePreparedConsume принимают только server-created exact consume intent:
acs:prepared:trigger-consume:PREPARED:TRIGGER:COST_INDEX,
authorization_ref=acs-prepared:PREPARED:TRIGGER:COST_INDEX.
Никакой HTTP route для этих envelopes или capability не добавлен.

Owner engine проверяет собственный binding/receipt/hash и exact reservation,
qty, item owner/kind/digest/version. Owner policy дополнительно проверяет SQL
prepared contract/cost/pins, original owner event, active execution/version,
real trigger event/hash и его frozen parent seal/targets, authenticated parent
author и membership. Current owner grant/generation перечитывается под прежним
owner guard, в том числе непосредственно перед mutation. Extra owner/item/grant
fields, другой cost/session/item/reservation/qty/key не разрешены.

Current UID остаётся автором trigger publication. OwnerProtocol сохраняет этот
UID в consume receipt. Только после проверок owner engine открывает private
scope **ровно одного** validated intent, вызывает существующий participate
consume и закрывает scope в finally. OwnerAccess object и uid() не заменяются.
Private scope недоступен адаптеру/HTTP, не допускает другой envelope или
standalone COMMIT. Нет universal privileged consume, global MyBB UID mutation,
new grant для trigger actor, прямого UPDATE qty из ACS или remove_item fallback.

Для нескольких item costs сначала проверяются все bindings. Owner version
между собственными consume допускает только цепочку фактических проверенных
owner receipts того же prepared/trigger/actor с непрерывными before→after.
Посторонняя Inventory mutation не маскируется таким продвижением версии.

### Recovery, expiry и schema

Read-only exact historical lookup разрешён тому же authenticated trigger author
при membership и подтверждённом stored intent, включая parent recovery_required;
он не выдаёт новые spending rights и не требует восстановления старого grant.
Successful receipt не отменяется последующим revoke. Owner receipt без ACS
terminal result — recovery barrier, не основание повторить механику/consume.
Binding/reservation/schema/outcome integrity failures откатывают весь parent.
Known revoked/expired/version-conflict применяют только прежнюю KB skip policy,
с сохранением unused reservation. Release остаётся прежним 9.1.1B owner protocol.

Необходимы две nullable колонки существующей af_advinv_reservations:
prepared_binding_json LONGTEXT и prepared_binding_hash CHAR(64) ascii_bin.
OwnerSchema::statements включает их для новой disposable установки.
OwnerSchema::upgradePrepared(mysqli, prefix) — явный operator-only DDL helper,
resumable по каждой колонке; не вызывается request/activation и отвергает ambient
transaction до DDL. Нет новых tables/ledger, ACS migrations 001–021 не меняются.
До отдельного owner schema upgrade новая предметная подготовка fail closed;
обычные owner операции не требуют этих колонок. Legacy obligations не получают
новые права автоматически. Installed acceptance остаётся NOT_VERIFIED.

## ACS-10.2.3 — Exact loot issuer grant

IMPLEMENTED, ограниченный owner profile consumable/ammo; installed acceptance
остаётся NOT_VERIFIED. Никакой общей ACS + Inventory + MyBB transaction нет.

Default Inventory owner policy по-прежнему запрещает grant. Новая code-only
`AF_ADVINV_ExactPropertyAccess` добавляет проверку **фактического полного envelope**.
OwnerProtocol вызывает её для grant preflight/lookup; PropertyOperations — до
transaction и повторно под owner guard. Прежние policy implementations не получают
новых grants. ACS policy `AF_ACS_LootGrantAccess` разрешает только один сохранённый
intent конкретного generated entry/closed allocation, не произвольный предмет GM.

Issue operation identity: `acs:loot:issue:<entry_id>:<allocation_version>`.
Authorization ref: `acs-loot-issue:<encounter_id>:<entry_id>:<allocation_version>`.
Provenance: `{system:acs, source_key:loot-entry:<entry_id>}` — не зависит от нового
client key, recipient или будущей correction version. Owner grant_sources
независимо запрещает повторную успешную выдачу provenance под другой key/UID.

В существующей ACS transaction сохраняются issue_operation_key entry, status
pending_issue, canonical owner envelope в operations с external_system/ref,
owner payload_hash и отдельный full-envelope hash в immutable preparation event.
Есть UNIQUE issue_operation_key в существующих loot_entries. Новой схемы/ledger нет.

Сервер проверяет confirmed outcome, generation hash/rolls/item pin, closed allocation
receipt/claims/lottery, immutable winner/qty/source и original issuer. Нормализация
owner payload использует существующий KB normalizer и точные сохранённые
meta_json bytes, только при совпадении semantic fingerprint/version с item pin.
Поддержан meta wrapper только `{rules: ...}` с тем же fingerprint: неизвестная
внешняя metadata не добавляется к pinned loot. Definition ref owner сохраняет
существующую форму `version=sha256:SHA256(meta_json)`, а не подменяет KB declared
version; обе связи остаются в ACS pin/intent. Действуют прежние owner 64 KiB bounds.

Grant v1 остаётся consumable/ammo, entity=equipment. Weapon/другие kinds, изменённая
KB definition, неподтверждённая metadata, отсутствующая KB/owner schema не получают
fallback через af_inv_add_item/Shop/прямой Inventory SQL. Причины:
ACS_LOOT_GRANT_KIND_UNSUPPORTED, ACS_LOOT_OWNER_DEFINITION_CHANGED,
ACS_LOOT_OWNER_METADATA_UNSUPPORTED, ACS_LOOT_KB_UNAVAILABLE либо owner schema code.
До допустимого intent сохраняется awaiting_issue; после prepare — pending_issue.

После ACS intent COMMIT InventoryOperationService атомарно CAS-ит prepared →
recovery_required **до** единственного dispatch. Owner grant выполняет собственную
transaction и возвращает durable receipt либо неизвестный результат. Перед owner
call проверяется отсутствие ACS locks/ambient transaction. Under owner guard ACS
policy делает только non-locking proof/role reads, без ACS lock acquisition или
native hooks; native access проверяется до owner boundary. Из Inventory не
вызываются ACS mutations.

Receipt подтверждает key/hash, actor/scope, provenance, qty, фактический item ID
и изменение inventory version именно winner UID. Generic Inventory acknowledgement
и отдельный loot entry acknowledgement имеют собственные ACS CAS/audit commits.
Только после обоих entry становится issued. Если второй commit не прошёл,
committed owner acknowledgement сохраняется, entry остаётся pending до reconcile.
Отказ owner — issue_rejected, тот же winner/key, без автоматического нового grant.

Повтор/неизвестный ACK использует прежний intent и owner lookup. not_found и
unavailable не считаются rejection/выдачей и не запускают повторный dispatch.
Prepared intent без dispatch marker может безопасно выполнить свой первый grant
после восстановления зависимости. Отдельный replay нового client key не меняет
owner key/recipient/qty. Recovery-only adapter не имеет grant permission.

Операции требуют POST/CSRF, текущего native/session GM и первоначального issuer UID.
Другой GM может читать audit, но не impersonate issuer или перевыпустить key.
Closed/archived session допускает этот scoped obligation write без возобновления
боя; current owner protocol такой grant не запрещает. Revoked issuer/native rights
или недоступный owner оставляют barrier с прежними source/winner/rolls. Реальная
передача прав recovery и proven-absence resend требуют отдельного контракта.

ACS-CHK-02 использует подтверждённый резерв и потребление по IC-INV-1 только на общем транзакционном соединении. Обязательный инструмент проверяется чтением Inventory. Квитанция расхода привязана к ключу попытки. Выдача требует отдельной авторизованной границы.

### ACP-сопоставление истории Shop

Для оплаченной строки Shop доказанный receipt item ID можно зафиксировать как коррекцию записи сверки. План и отмена архивируются в транзакции Inventory. Активные резервы и подготовленные операции блокируют коррекцию. Shop replay и lookup читают исходную квитанцию. ACS продолжает использовать собственные receipts, неизменяемые snapshots и прежнее состояние резервов. [ACP-сверка](../addons/advancedinventory/INTEGRATIONS.md#коррекция-исторической-связи-shop).

Окончательное решение AF-MNT-D01 распространяется на исторические записи без доказанной причинности. Они сохраняются без объединения и списания. Совпадение предмета и остатка и отсутствие квитанции остаются диагностическими признаками. Покупки, квитанции и живые резервы продолжают принадлежать исходным операциям. ACP-коррекция относится только к подтверждённому сопоставлению при сверке.

## ACS-CYBERNETICS-01

`af_advinv_implants` использует Inventory ID как первичный ключ и индекс `uid,sheet_id,item_id` для проекций. Строка содержит владельца, лист, позицию, флаги активности и исправности и версию определения. Таблица InnoDB создаётся через существующие install/activate. Удаление установки оставляет исходный экземпляр в сумке. Исторические квитанции сохраняются в существующих `grant_sources`.

`af_advinv_installed_implants(uid,sheetId,locked)` читает состояние для уже авторизованного листа. `af_advinv_apply_implant_procedure(uid,sheetId,plan,operation)` применяется из общей транзакции ACS после проверки владельца и совместимости. Путь захватывает владельческий fence, подтверждает прежнее состояние, сохраняет квитанцию `source_system=implant` с хешами, пином, экземпляром и before/after. Повтор с прежней идентичностью возвращает ту же квитанцию. Изменение связанного материала, валюты или установки откатывается при отказе общего commit.

Операции передачи, продажи, расходования и обычной экипировки проходят владельческие проверки. Установленный экземпляр требует медицинского удаления. Для ShopDelivery применяется существующая квитанция с уникальным ID экземпляра. [Транзакционный путь](ACS_INTENT_EVENT_CONTRACT.md#acs-cybernetics-01)

## Turnless публикация ACS-R3-COMBAT-01

Авторизованные повреждение, отключение и ремонт собственного установленного изделия могут применяться в общей транзакции turnless Writer. Назначение, пин и прежнее состояние сверяются с подтверждённым планом. История ACS ссылается на существующую Inventory-квитанцию. Пропуск владельца, неактуальность экземпляра и повторная публикация проходят штатные проверки хеша и идентичности. [Событие и повтор](ACS_INTENT_EVENT_CONTRACT.md#acs-r3-combat-01)

## APETS-COMBAT-01 — лакомство питомника

AdvancedPets входит в существующий `AF_ADVINV_WriterBoundary::run()` под guard UID. После блокировки операции коллекции и экземпляра он проверяет вид и HP, затем применяет `reserve` и `consume` через внутренний owner participant с Inventory scope `owner:<uid>`. Версия Inventory приходит из подтверждения, полномочия и CSRF проверяет Inventory. Квитанция расхода до внешнего COMMIT предварительная. Результат расхода и квитанция с изменением HP становятся durable вместе. При потере ответа повтор исходного ключа проверяет квитанцию владельца питомца; списание под другим ключом для такого повтора недопустимо.
