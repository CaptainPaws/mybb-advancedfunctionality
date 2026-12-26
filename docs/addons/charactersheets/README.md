# CharacterSheets (`charactersheets`)

Листы персонажей и потребление KB Meta JSON.

Владелец листа/ARPG calculator/read-only combat snapshot. Подтверждённые стартовые дополнения CharacterWorkflow доступны в авторизованной проекции компетенций. KB canon and definitions, Inventory writer, ThreadFields/Workflow sources, Balance/ATF/APUI/AET/Appearance. EP max: (base origin+archetype+flat) × (1+sum(percent)/100), half_up/clamp; B2 заменяет base; no double count, energy DTO read-only. ACS текущие HP/EP не записывает обратно.

- Исходники: [manifest](../../../inc/plugins/advancedfunctionality/addons/charactersheets/manifest.php), [bootstrap](../../../inc/plugins/advancedfunctionality/addons/charactersheets/charactersheets.php). Доставка frontend: `contextual`; явно найденные routes: `charactersheets.php`. Полную конфигурацию и lifecycle читать в коде.
- [Интеграции и контракты](INTEGRATIONS.md) · [ROADMAP](../../ROADMAP.md) · [AGENTS](../../../AGENTS.md) · [Core](../../ARCHITECTURE.md).

Срез 42065223; runtime не проверялся.

ACS-CMP-01 предоставляет `af_charactersheets_read_competencies()` для авторизованного чтения компетенций и типизированных источников. Публичная проекция использует локализованные ранги. Эффективные значения и происхождение доступны через серверный контракт. [Контракт компетенций и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-cmp-01--каталог-и-авторизованное-чтение-компетенций).

ACS-SPEC-01 добавляет серверный af_charactersheets_preview_specializations(). Проекция использует проверенный снимок CS, сначала определяет исходные ранги и передаёт допущенные специализации существующему resolver. [Контракт специализаций и ручная приёмка](../../contracts/ACS_MECHANICAL_PROPERTIES_CONTRACT.md#acs-spec-01--каталог-и-проверка-специализаций).
