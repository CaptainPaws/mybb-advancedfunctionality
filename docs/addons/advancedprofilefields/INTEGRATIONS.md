# AdvancedProfileFields — интеграции

Владелец системных/дополнительных полей и secondary avatar. ATF usercp_avatar shell, Gallery media, APUI/Appearance/Messenger guarded.

При штатном Enable APF восстанавливает собственные патчи и очищает кэш изменённых наборов. ACP показывает остаточные и неполные маркеры. Шаблоны из активного каталога ATF не патчатся. Disable оставляет системные значения полей и secondary avatar.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [CONTEXTUAL_PROFILE_ADDONS_MIGRATION.md](../../design/frontend/CONTEXTUAL_PROFILE_ADDONS_MIGRATION.md)
- [usercp-avatar-editor.md](../../design/gallery/usercp-avatar-editor.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Реактивация сохраняет значения и использует штатные APF patches. Включённые Appearance, APUI, ATF и AdvancedMessenger блокируют Purge значений APF.
