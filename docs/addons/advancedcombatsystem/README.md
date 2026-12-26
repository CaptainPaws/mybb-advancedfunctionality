# AdvancedCombatSystem (`advancedcombatsystem`)

Боевая система и интеграционные адаптеры.

ACS владеет боевым состоянием, round/AP/HP, snapshots, sealed tape, журналом и recovery; Domain вычисляет, Application оркестрирует, Infrastructure хранит/адаптирует, Presentation рисует. KB — pinned definitions/B1/B2; CS — read-only snapshot и energy.ep_max, ACS — будущий current EP. Inventory — equipment/custody/reserve/grant writer и receipts, Balance — награды только через подтверждённый owner contract, ATF — slots, AE — единственная native форма, MyBB — post lifecycle, AAM — outbox. PermanentPetSource read/choices без штатной коллекции; AFE не зависимость. Этап 11 в коде, R3-01.5, Testpack EP и Equipment реализованы; публикация/installed gate и R3 combat EP не подтверждены.

- Исходники: [manifest](../../../inc/plugins/advancedfunctionality/addons/advancedcombatsystem/manifest.php), [bootstrap](../../../inc/plugins/advancedfunctionality/addons/advancedcombatsystem/advancedcombatsystem.php). Доставка frontend: `contextual`. Полную конфигурацию и lifecycle читать в коде.
- [Интеграции и контракты](INTEGRATIONS.md) · [ROADMAP](../../ROADMAP.md) · [AGENTS](../../../AGENTS.md) · [Core](../../ARCHITECTURE.md).

При включении ACS через ACP AdvancedFunctionality сначала запускает штатную установку для пустой схемы или штатное обновление при `ACS_MIGRATION_INCOMPLETE`. Затем активация проверяет готовность схемы. Если checksum незавершённой миграции не совпадает или обнаружено расхождение схемы, включение блокируется с диагностикой ACS.

Срез 42065223; runtime не проверялся.

Частичная ручная проверка владельцем 06.12.2026: Теневой зверь добавлен с ожиданием следующего раунда, три EP-предмета, equip/unequip работают. Публикацию и полную матрицу это не подтверждает; сетка два кольца + амулет реализована, ждёт ручной приёмки.

ACS-FOUND-01 предоставляет изолированное серверное чтение механических свойств с происхождением вкладов. Клиентские и боевые вызовы используют существующие контракты. [Механические свойства персонажа](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md).

[ACS-FOUND-02 и закрепление игровой политики](../../contracts/ACS_INTENT_EVENT_CONTRACT.md).

[Правила эпизода и управляемая миграция](../../contracts/ACS_EPISODE_RULESET_CONTRACT.md).

[Политика небоевых проверок](../../contracts/ACS_CHECK_POLICY_CONTRACT.md).

Исходники ACS-GAMEPLAY-CORE-01 описаны в [roadmap расширения](../../design/acs/ACS_EXTENSION_ROADMAP.md#acs-gameplay-core-01). Установленная приёмка остаётся NOT_VERIFIED.
