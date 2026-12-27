# AdvancedMenu — интеграции

Владеет navigation/menu, ATF shell; Messenger/AAM/AccountSwitcher/HeaderWelcomeAvatar guarded connections.

Карта исторически обнаруженных связей (не декларация hard dependencies): [advancedmessenger](../advancedmessenger/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ATF_MODCP_ARCHITECTURE_NAVIGATION_CONTRACT.md](../../contracts/ATF_MODCP_ARCHITECTURE_NAVIGATION_CONTRACT.md)
- [ATF_PAGE_SHELL_CONTRACT.md](../../contracts/ATF_PAGE_SHELL_CONTRACT.md)
- [ATF_UCP_ARCHITECTURE_NAVIGATION_CONTRACT.md](../../contracts/ATF_UCP_ARCHITECTURE_NAVIGATION_CONTRACT.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

Языковой контракт Core использует секции `russian` и `english` в манифесте. Существующие ключи сохранены.

## AdvancedChronology

Для хронологии и Episode Checker администратор добавляет две ссылки CUSTOM. Хук `af_advancedmenu_custom_badge` принимает нормализованный URL и поставляет счётчик с доступной подписью. Chronology отвечает только для локального Episode Checker и считает подтверждённые ходы текущего аккаунта. Шаблон использует `{$af_am_badge}`. [Установка и размещение](../advancedchronology/README.md#установка)
