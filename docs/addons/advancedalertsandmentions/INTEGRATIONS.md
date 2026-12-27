# Advanced Alerts and Mentions — интеграции

Владелец уведомлений и cleanup. ATF/Menu отображают, ACS bounded outbox требует owner dedupe/ACK; AAS guarded af_aam_add_alert.

Карта исторически обнаруженных связей (не декларация hard dependencies): [adaptivethemeframework](../adaptivethemeframework/README.md), [advancedmenu](../advancedmenu/README.md). Проверять актуальный enabled/capability, ACL и версию контракта; отсутствующий owner ограничивает зависимую операцию, не допускает прямых writes или принудительного bootstrap.

## Детальные контракты (читать выборочно)

- [ACS_INTEGRATION_CONTRACTS.md](../../contracts/ACS_INTEGRATION_CONTRACTS.md)

[Исторический реестр](https://github.com/CaptainPaws/mybb-advancedfunctionality/blob/4206522321736e5b2433686517d040889628b7e7/docs/MODULES.md) · [Назначение](README.md).

## AdvancedChronology

AAM 1.1.5 расширяет существующие транзакционные квитанции событиями `achron_*`. Пакет включает ID эпизода и события, но не включает пользовательский контент. AAM перепроверяет намерение через владельческий адаптер в транзакции доставки. При показе уведомления ссылка формируется для текущего зрителя после проверки ACL. Действующие типы и сообщения ACS используют прежний контракт. [Доставка и восстановление](../advancedchronology/INTEGRATIONS.md#aam-aas-и-advancedmenu)
