# Advanced Shop (`advancedshop`)

Магазин; владелец `af_shop_orders`.

- Исходники: [manifest](../../../inc/plugins/advancedfunctionality/addons/advancedshop/manifest.php), [bootstrap](../../../inc/plugins/advancedfunctionality/addons/advancedshop/advancedshop.php). Доставка frontend: `contextual`; явно найденные routes: `shop.php`, `shop_manage.php`, `misc.php`. Полную конфигурацию и lifecycle читать в коде.
- [Интеграции и контракты](INTEGRATIONS.md) · [ROADMAP](../../ROADMAP.md) · [AGENTS](../../../AGENTS.md) · [Core](../../ARCHITECTURE.md).

Срез 42065223; runtime не проверялся.

Старые заказы можно сопоставить с выдачами и проводками из раздела сверки в ACP Inventory. Разные заказы сохраняются отдельно, даже если они пополнили один стек.
