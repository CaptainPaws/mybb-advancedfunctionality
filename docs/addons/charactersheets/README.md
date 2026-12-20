# CharacterSheets (`charactersheets`)

Листы персонажей и потребление KB Meta JSON.

Владелец листа/ARPG calculator/read-only combat snapshot. KB canon and definitions, Inventory writer, ThreadFields/Workflow sources, Balance/ATF/APUI/AET/Appearance. EP max: (base origin+archetype+flat) × (1+sum(percent)/100), half_up/clamp; B2 заменяет base; no double count, energy DTO read-only. ACS текущие HP/EP не записывает обратно.

- Исходники: [manifest](../../../inc/plugins/advancedfunctionality/addons/charactersheets/manifest.php), [bootstrap](../../../inc/plugins/advancedfunctionality/addons/charactersheets/charactersheets.php). Доставка frontend: `contextual`; явно найденные routes: `charactersheets.php`. Полную конфигурацию и lifecycle читать в коде.
- [Интеграции и контракты](INTEGRATIONS.md) · [ROADMAP](../../ROADMAP.md) · [AGENTS](../../../AGENTS.md) · [Core](../../ARCHITECTURE.md).

Срез 42065223; runtime не проверялся.
