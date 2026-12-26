# Advanced Inventory — интеграции

Владелец экземпляров, количества, экипировки, custody/reservations и writer. KB definitions, Shop grants, CS read equipped, ACS owner receipt. R3 ring_1/ring_2/amulet/artifact, 7 armor, legacy accessory_1/2 сохранять, CAS замены, одно активное оружие, сумка не даёт бонус.

В ACP есть предпросмотр коллизий фильтров, известных подтипов и диагностика старых источников импорта. Legacy repair не меняет активные резервы и receipts ACS.

Миграция подтипов и фильтров выполняется при штатном включении владельца. Сосуществующие legacy и canonical фильтры сохраняются при конфликте. CharacterSheets пишет состояние экипировки через Inventory, применение оформлений использует Appearance.

Карта исторически обнаруженных связей (не декларация hard dependencies): [advancedappearance](../advancedappearance/README.md), [advancedshop](../advancedshop/README.md), [charactersheets](../charactersheets/README.md), [knowledgebase](../knowledgebase/README.md), [characterworkflow](../characterworkflow/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ACS_INVENTORY_OWNER_PROTOCOL.md](../../contracts/ACS_INVENTORY_OWNER_PROTOCOL.md)
- [ACS_INVENTORY_OWNER_REQUEST.schema.json](../../contracts/ACS_INVENTORY_OWNER_REQUEST.schema.json)
- [INVENTORY_SHOP_APPEARANCE_FRONTEND_CONTEXT_MATRIX.md](../../design/frontend/INVENTORY_SHOP_APPEARANCE_FRONTEND_CONTEXT_MATRIX.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

[Ссылки ACS на существующие квитанции Inventory](../../contracts/ACS_INTENT_EVENT_CONTRACT.md#стоимость-и-владельцы).

Современная квитанция Shop связывается по order ID + line; проверяются идентификаторы и хэши payload/результата. Отсутствие квитанции направляет на сверку с Shop и Balance. Повторная выдача из сверки недоступна.
