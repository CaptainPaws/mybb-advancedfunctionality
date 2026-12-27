# AdvancedCombatSystem — интеграции

ACS владеет боевым состоянием, round/AP/HP, snapshots, sealed tape, журналом и recovery; Domain вычисляет, Application оркестрирует, Infrastructure хранит/адаптирует, Presentation рисует. KB — pinned definitions/B1/B2; CS — read-only snapshot и energy.ep_max, ACS — будущий current EP. Inventory — equipment/custody/reserve/grant writer и receipts, Balance — награды только через подтверждённый owner contract, ATF — slots, AE — единственная native форма, MyBB — post lifecycle, AAM — outbox. PermanentPetSource read/choices без штатной коллекции в текущем коде. Утверждённый владелец будущей коллекции — [AdvancedPets](../advancedpets/INTEGRATIONS.md). Classic работает без AFE. Tactical вызывает AFE для пространственных расчётов; PHP сохраняет ACL, состояние и commit. Этап 11 в коде, R3-01.5, Testpack EP и Equipment реализованы; публикация/installed gate и R3 combat EP не подтверждены.

Карта исторически обнаруженных связей (не декларация hard dependencies): [knowledgebase](../knowledgebase/README.md), [charactersheets](../charactersheets/README.md), [adaptivethemeframework](../adaptivethemeframework/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ACS_4_1_2_GATEWAY_CONTRACT.md](../../contracts/ACS_4_1_2_GATEWAY_CONTRACT.md)
- [ACS_INTEGRATION_CONTRACTS.md](../../contracts/ACS_INTEGRATION_CONTRACTS.md)
- [ACS_INVENTORY_OWNER_PROTOCOL.md](../../contracts/ACS_INVENTORY_OWNER_PROTOCOL.md)
- [ACS_INVENTORY_OWNER_REQUEST.schema.json](../../contracts/ACS_INVENTORY_OWNER_REQUEST.schema.json)
- [ACS_KB_FORMULA_CONTRACT.md](../../contracts/ACS_KB_FORMULA_CONTRACT.md)
- [ACS_KB_MECHANICS_CONTRACT.md](../../contracts/ACS_KB_MECHANICS_CONTRACT.md)
- [ACS_KB_NORMALIZATION_CONTRACT.md](../../contracts/ACS_KB_NORMALIZATION_CONTRACT.md)
- [ACS_4_1_4A_ENGINE_MIGRATION_PLAN.md](../../design/acs/ACS_4_1_4A_ENGINE_MIGRATION_PLAN.md)
- [ACS_BALANCE_DECISIONS.md](../../design/acs/ACS_BALANCE_DECISIONS.md)
- [ACS_COMBAT_RESOLVER_DESIGN.md](../../design/acs/ACS_COMBAT_RESOLVER_DESIGN.md)
- [ACS_MASTER_SPECIFICATION.md](../../design/acs/ACS_MASTER_SPECIFICATION.md)
- [ACS_R3_GAMEPLAY_SPECIFICATION.md](../../design/acs/ACS_R3_GAMEPLAY_SPECIFICATION.md)
- [ACS_R3_PET_INTEGRATION_CONTRACT.md](../../design/acs/ACS_R3_PET_INTEGRATION_CONTRACT.md)
- [ACS_STAGE_11_MANUAL_ACCEPTANCE_CHECKLIST.md](../../design/acs/ACS_STAGE_11_MANUAL_ACCEPTANCE_CHECKLIST.md)
- [ACS_TECHNICAL_ARCHITECTURE.md](../../design/acs/ACS_TECHNICAL_ARCHITECTURE.md)
- [ACS_TESTPACK_01_MANUAL_SETUP.md](../../design/acs/ACS_TESTPACK_01_MANUAL_SETUP.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

[Реестр решений ACS](../../design/acs/ACS_ARCHITECTURE_DECISIONS.md) · [Tactical и Scene Panel](../../design/acs/ACS_TACTICAL_SPECIFICATION.md).

ACS-FOUND-01 предоставляет изолированное серверное чтение механических свойств с происхождением вкладов. Клиентские и боевые вызовы используют существующие контракты. [Механические свойства персонажа](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md).

[Намерения, владельческие операции, игровые события и аудитория](../../contracts/ACS_INTENT_EVENT_CONTRACT.md).

[Правила эпизода и управляемая миграция](../../contracts/ACS_EPISODE_RULESET_CONTRACT.md).

[Политика небоевых проверок](../../contracts/ACS_CHECK_POLICY_CONTRACT.md).

Экономика AP/EP и небоевые проверки используют [закрепление эпизода](../../contracts/ACS_EPISODE_RULESET_CONTRACT.md#индивидуальный-ap-r3), [контракт проверок](../../contracts/ACS_CHECK_POLICY_CONTRACT.md#подтверждение-попытки) и [подтверждение последствий](../../contracts/ACS_INTENT_EVENT_CONTRACT.md#последствия-небоевой-проверки).

### Небоевые проверки и владельцы ресурсов

KnowledgeBase поставляет глобальные и закреплённые определения действий. Builder показывает разрешённый выбор исполнителя и определения в подготовке. Внутри сессии немедленный и GM-маршруты используют ACS Effects, Inventory и Balance на одном авторитетном соединении. Balance подтверждает списание или возврат токенов собственной квитанцией. Вне сессии CharacterSheets и разрешённая ATF-тема дают контекст для ограниченной проверки без расходов и последствий через OperationStore.

Небоевой Seal фиксирует определение, состояние, прозу и результат без публикации. Для опубликованного результата требуется адаптация Stage 4 Gateway, Writer и Recovery к идентичности вне боевого хода. Подробнее в [матрице ACS-GAMEPLAY-CORE-02](../../design/acs/ACS_EXTENSION_ROADMAP.md#acs-gameplay-core-02).

### ACS-GAMEPLAY-CORE-03

Миграция `033_turnless_publication` расширяет существующие Draft, Seal, журнал, post links, результаты и квитанции nullable-идентичностью. Реальные боевые turn сохраняют свою уникальность. Для небоевой проверки фиксируются автор, лист, тема и форум, контекст, определение, зависимости, текст и одна серверная выборка. За пределами сессии используются `check_outside_preview`, `check_outside_execute` и `check_outside_seal` существующего XMLHTTP. Выданный draft_id открывает тот же `newreply.php?tid=…&acs_draft=…`.

Stage 4 записывает POSTING перед передачей управления MyBB. Writer подтверждает исходный PID, повторно сверяет Seal и применяет разрешённые последствия в одной транзакции ACS, Inventory и Balance. Нативное редактирование уже опубликованного текста не повторяет механику. Recovery сначала проверяет квитанцию. Если PID неизвестен, действует карантин без автоматической подстановки поста. Публикационный test gate и production ограничения сохраняются.

Внешний Clock и переходы progress без согласованного сопоставления степеней закрыты. Владельческие эффекты, стадии и критерии приёмки перечислены в [матрице ACS-GAMEPLAY-CORE-03](../../design/acs/ACS_EXTENSION_ROADMAP.md#acs-gameplay-core-03).

В **Совместимости окружения** Core использует read-only Migrations::status() и показывает подтверждённую ревизию, текущий шаг и объект. Штатное обновление вызывает af_advancedcombatsystem_upgrade() с правом ACS lifecycle, а незавершённая миграция при включении использует механизм #1366. [Обновление MyBB и восстановление](../../ARCHITECTURE.md#обновление-mybb-и-восстановление).

AF-POST-SYNC-01. Подтверждённый COMMITTED receipt публикует acs:publication-confirmed. Панель читает существующий авторизованный fragment; Builder сохраняет версии, recovery и черновик по своему контракту. Installed gates действуют. [Контракт Post Sync](../../contracts/AF_POST_SYNC_CONTRACT.md)
