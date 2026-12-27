# Advanced Shop — интеграции

Владелец каталога/заказов af_shop_orders и checkout; KB definitions, Balance currency, Inventory grants, Appearance slot grants. Не мигрировать чужую schema; absent owner блокирует checkout.

Shop обновляет собственную схему при штатном включении или обновлении. Слоты выдаются через owner API AdvancedAppearance. Старый оплаченный заказ возвращается по checkout key без повторной выдачи.

Карта исторически обнаруженных связей (не декларация hard dependencies): [advancedappearance](../advancedappearance/README.md), [balance](../balance/README.md), [knowledgebase](../knowledgebase/README.md), [advancedinventory](../advancedinventory/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ACS_INVENTORY_OWNER_PROTOCOL.md](../../contracts/ACS_INVENTORY_OWNER_PROTOCOL.md)
- [ACS_INVENTORY_OWNER_REQUEST.schema.json](../../contracts/ACS_INVENTORY_OWNER_REQUEST.schema.json)
- [ADVANCED_APPEARANCE_SHOP_SLOTS.md](../../contracts/ADVANCED_APPEARANCE_SHOP_SLOTS.md)
- [INVENTORY_SHOP_APPEARANCE_FRONTEND_CONTEXT_MATRIX.md](../../design/frontend/INVENTORY_SHOP_APPEARANCE_FRONTEND_CONTEXT_MATRIX.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Сверка использует исходный order ID и line. Она читает Inventory receipts, grants слотов Appearance и связанные проводки Balance, сохраняя историю заказов.

Сверка Inventory может подтвердить или отозвать отдельное сопоставление с доказанным receipt item ID. Lookup и повтор доставки читают оригинальную Shop receipt. [Контракт коррекции](../advancedinventory/INTEGRATIONS.md#коррекция-исторической-связи-shop).

## ACS-CYBERNETICS-01

Покупка импланта использует штатное предложение KB, сверку цены, списание Balance и квитанцию ShopDelivery. Результат доставки — отдельный предмет Inventory qty=1. [Правила интеграции](../../contracts/ARPG_INTEGRATION_CONTRACT.md#владение-проекция-и-публикация)
