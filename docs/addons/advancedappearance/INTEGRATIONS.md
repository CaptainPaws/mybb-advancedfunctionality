# AdvancedAppearance — интеграции

Владелец визуальных пресетов, назначений, масок, slot grants и af_aa_active. ATF/APUI/AET рендерят, APF даёт avatar, AE — font API, ASB — содержимое подписи, Shop — выдача через согласованный owner API.

Legacy-коллизии назначений исправляются в ACP владельцем с сохранением исходных строк в закрытом архиве. Обычное назначение при коллизии возвращает диагностический отказ.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md), [advancedelementtheme](../advancedelementtheme/README.md), [advancedprofilefields](../advancedprofilefields/README.md), [advancededitor](../advancededitor/README.md), [advancedshop](../advancedshop/README.md), [advancedsignaturebuilder](../advancedsignaturebuilder/README.md), [advancedprofileui](../advancedprofileui/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ADVANCED_APPEARANCE_PERSONAL_PRESETS.md](../../contracts/ADVANCED_APPEARANCE_PERSONAL_PRESETS.md)
- [ADVANCED_APPEARANCE_POST_MASKS.md](../../contracts/ADVANCED_APPEARANCE_POST_MASKS.md)
- [ADVANCED_APPEARANCE_SHOP_SLOTS.md](../../contracts/ADVANCED_APPEARANCE_SHOP_SLOTS.md)
- [ADVANCED_APPEARANCE_STUDIO_CONTRACT.md](../../contracts/ADVANCED_APPEARANCE_STUDIO_CONTRACT.md)
- [ADVANCED_APPEARANCE_SURFACES.md](../../contracts/ADVANCED_APPEARANCE_SURFACES.md)
- [ADVANCED_APPEARANCE_WORKSHOP.md](../../contracts/ADVANCED_APPEARANCE_WORKSHOP.md)
- [advancedappearance-background-layers.md](../../design/appearance/advancedappearance-background-layers.md)
- [advancedappearance-postbit-studio.md](../../design/appearance/advancedappearance-postbit-studio.md)
- [apstudio-avatar-scaling.md](../../design/appearance/apstudio-avatar-scaling.md)
- [apstudio-mask-quick-edit-avatar.md](../../design/appearance/apstudio-mask-quick-edit-avatar.md)
- [apstudio-postbit-overlay.md](../../design/appearance/apstudio-postbit-overlay.md)
- [apstudio-postbit-preview-fields.md](../../design/appearance/apstudio-postbit-preview-fields.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Восстановление legacy-назначений использует owner advisory lock Shop/Inventory/Appearance, прежние ID и сверку сохранённого назначения, предметов, резервов, операций и slot grants. Снимок с изменившимися зависимостями отклоняется.
