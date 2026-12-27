# Advanced Inventory (`advancedinventory`)

Инвентарь и выдача предметов.

Владелец экземпляров, количества, экипировки, custody/reservations и writer. KB definitions, Shop grants, CS read equipped, ACS owner receipt. R3 ring_1/ring_2/amulet/artifact, 7 armor, legacy accessory_1/2 сохранять, CAS замены, одно активное оружие, сумка не даёт бонус.

- Исходники: [manifest](../../../inc/plugins/advancedfunctionality/addons/advancedinventory/manifest.php), [bootstrap](../../../inc/plugins/advancedfunctionality/addons/advancedinventory/advancedinventory.php). Доставка frontend: `contextual`; явно найденные routes: `inventory.php`, `inventories.php`, `abilities.php`, `member.php`, `misc.php`. Полную конфигурацию и lifecycle читать в коде.
- [Интеграции и контракты](INTEGRATIONS.md) · [ROADMAP](../../ROADMAP.md) · [AGENTS](../../../AGENTS.md) · [Core](../../ARCHITECTURE.md).

Срез 42065223; runtime не проверялся.

ACP Inventory показывает сверку исторических выдач по UID, заказам и предмету. Предпросмотр исправления и восстановления подтипа использует исходную запись и текущую версию владельца.

Инструмент сверки подтверждает историческую связь оплаченной строки Shop с item ID из проверенной квитанции. Отмена коррекции записывается в архив. Записи без доказанной истории создания, расхода и последующих выдач сохраняются без изменений и доступны для диагностики. [Контракт сверки](INTEGRATIONS.md).
